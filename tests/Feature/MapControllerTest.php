<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MapControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get(route('map'));

        $response->assertRedirect(route('login'));
    }

    public function test_verified_user_can_open_the_customer_map(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('map.view');
        $customer = Customer::factory()->create(['name' => 'Acme Rete']);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'POP Roma',
            'lat' => 41.902782,
            'lng' => 12.496366,
        ]);

        $response = $this->actingAs($user)->get(route('map'));

        $response
            ->assertOk()
            ->assertSee('Mappa sedi')
            ->assertSee('Acme Rete')
            ->assertSee('POP Roma')
            ->assertSee('leaflet.markercluster', false)
            ->assertSee('customer-map-cluster', false)
            ->assertSee('1 clienti · 1 sedi visibili');
    }

    public function test_map_reports_sites_without_coordinates(): void
    {
        // Impedisce alla geolocalizzazione automatica (vedi
        // CustomerSiteObserver) di riempire da sola le coordinate della
        // sede: qui vogliamo proprio testare il caso "senza posizione".
        Queue::fake();

        $user = User::factory()->create();
        $user->givePermissionTo('map.view');
        $customer = Customer::factory()->create(['name' => 'Cliente Napoli']);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Centro',
            'lat' => null,
            'lng' => null,
        ]);

        $response = $this->actingAs($user)->get(route('map'));

        $response
            ->assertOk()
            ->assertSee('1 senza posizione')
            ->assertSee('Cliente Napoli · Sede Centro');
    }
}
