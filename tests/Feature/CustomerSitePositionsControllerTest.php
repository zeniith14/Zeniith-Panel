<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CustomerSitePositionsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get(route('settings.customer-site-positions.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_technician_cannot_manage_site_positions(): void
    {
        $technician = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($technician)->get(route('settings.customer-site-positions.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_filter_sites_without_coordinates(): void
    {
        // Impedisce alla geolocalizzazione automatica (vedi
        // CustomerSiteObserver) di riempire da sola le coordinate: qui
        // vogliamo proprio testare il filtro "senza posizione".
        Queue::fake();

        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['name' => 'Rete Vesuvio']);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Napoli',
            'lat' => null,
            'lng' => null,
        ]);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Roma',
            'lat' => 41.902782,
            'lng' => 12.496366,
        ]);

        $response = $this->actingAs($admin)->get(route('settings.customer-site-positions.index', [
            'status' => 'unmapped',
            'q' => 'Napoli',
        ]));

        $response
            ->assertOk()
            ->assertSee('Rete Vesuvio')
            ->assertSee('Sede Napoli')
            ->assertDontSee('Sede Roma');
    }

    public function test_admin_can_save_manual_coordinates(): void
    {
        // Niente chiamate HTTP reali in background dalla geolocalizzazione
        // automatica: qui testiamo solo il salvataggio manuale.
        Queue::fake();

        $admin = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create(['lat' => null, 'lng' => null]);

        $response = $this->actingAs($admin)->patch(route('settings.customer-site-positions.update', $site), [
            'lat' => 40.851799,
            'lng' => 14.268120,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customer_sites', [
            'id' => $site->id,
            'lat' => 40.851799,
            'lng' => 14.268120,
            'position_source' => 'manual',
        ]);
    }

    public function test_admin_can_geocode_a_site_from_its_address(): void
    {
        // Isola il pulsante "Geolocalizza dall'indirizzo" (azione esplicita
        // dell'admin) dalla geolocalizzazione automatica in background che
        // partirebbe comunque alla creazione della sede.
        Queue::fake();

        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '40.851799', 'lon' => '14.268120'],
            ]),
        ]);

        $admin = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create([
            'address' => 'Piazza del Plebiscito',
            'postal_code' => '80132',
            'city' => 'Napoli',
            'province' => 'NA',
            'lat' => null,
            'lng' => null,
        ]);

        $response = $this->actingAs($admin)->post(route('settings.customer-site-positions.geocode', $site));

        $response->assertRedirect();
        $this->assertDatabaseHas('customer_sites', [
            'id' => $site->id,
            'lat' => 40.851799,
            'lng' => 14.268120,
            'position_source' => 'automatic',
        ]);
    }
}
