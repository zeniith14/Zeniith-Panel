<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DaneaSync\Support\DaneaLink;
use Tests\TestCase;

class ClientsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_list_shows_green_indicator_only_for_zeniith_connectivity_customers(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $zeniithCustomer = Customer::factory()->create([
            'name' => 'Cliente con Zeniith',
        ]);
        DaneaLink::save($zeniithCustomer, '00001', ['data' => ['connectivity' => true]]);
        $customerWithoutConnectivity = Customer::factory()->create([
            'name' => 'Cliente senza connettività',
        ]);
        DaneaLink::save($customerWithoutConnectivity, '00002', ['data' => ['connectivity' => false]]);

        $response = $this->actingAs($admin)->get(route('clients.index'));

        $response
            ->assertOk()
            ->assertSee('data-zeniith-connectivity-indicator="'.$zeniithCustomer->id.'"', false)
            ->assertDontSee('data-zeniith-connectivity-indicator="'.$customerWithoutConnectivity->id.'"', false)
            ->assertSee('Connettività Zeniith attiva');
    }

    public function test_client_list_keeps_the_sites_row_inside_the_same_alpine_scope_as_the_toggle_button(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Filiale test']);

        // L'x-data con "open: false" deve avvolgere sia la riga con la freccia
        // sia la riga delle sedi (x-show="open"): se resta sulla sola prima
        // riga, la seconda non vede "open" e le sedi risultano sempre aperte.
        $html = $this->actingAs($admin)->get(route('clients.index'))->assertOk()->getContent();

        $scopeStart = strpos($html, '<tbody x-data="{ open: false }"');
        $this->assertNotFalse($scopeStart);
        $scopeEnd = strpos($html, '</tbody>', $scopeStart);
        $scope = substr($html, $scopeStart, $scopeEnd - $scopeStart);

        $this->assertStringContainsString('@click="open = !open"', $scope);
        $this->assertStringContainsString('x-show="open"', $scope);
        $this->assertStringContainsString('Filiale test', $scope);
    }

    public function test_client_list_searches_customer_fields(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        Customer::factory()->create(['name' => 'Alfa Impianti']);
        Customer::factory()->create(['name' => 'Beta Servizi', 'vat_number' => 'IT12345678901']);

        $response = $this->actingAs($admin)->get(route('clients.index', ['q' => '123456']));

        $response
            ->assertOk()
            ->assertSee('Beta Servizi')
            ->assertDontSee('Alfa Impianti')
            ->assertSee('1 risultati per');
    }

    public function test_client_list_searches_customer_sites(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $matchingCustomer = Customer::factory()->create(['name' => 'Cliente con magazzino']);
        $otherCustomer = Customer::factory()->create(['name' => 'Cliente non collegato']);
        CustomerSite::factory()->for($matchingCustomer)->create(['city' => 'Marcianise']);
        CustomerSite::factory()->for($otherCustomer)->create(['city' => 'Napoli']);

        $response = $this->actingAs($admin)->get(route('clients.index', ['q' => 'Marcianise']));

        $response
            ->assertOk()
            ->assertSee('Cliente con magazzino')
            ->assertDontSee('Cliente non collegato');
    }

    public function test_client_page_distinguishes_legal_and_operational_sites(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede principale',
            'site_type' => 'legal',
        ]);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Magazzino',
            'site_type' => 'operational',
        ]);

        $this->actingAs($admin)
            ->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Sede legale')
            ->assertSee('Sede operativa');
    }

    public function test_danea_code_cannot_be_assigned_to_two_customers(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042');

        $this->actingAs($admin)->post(route('clients.store'), [
            'name' => 'Cliente duplicato',
            'danea_code' => '00042',
        ])->assertSessionHasErrors('danea_code');

        $this->assertSame(1, DaneaLink::query(Customer::class)->where('external_code', '00042')->count());
    }

    public function test_customer_can_keep_its_own_danea_code_when_updated(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042');

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => 'Cliente aggiornato',
            'danea_code' => '00042',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Cliente aggiornato',
        ]);
        $this->assertSame('00042', DaneaLink::of($customer->fresh())->external_code);
    }
}
