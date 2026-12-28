<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiagnosticsControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Finge le risposte JSON-RPC di un Zabbix vero e raggiungibile: ogni
     * chiamata (hostgroup.get/host.get/item.get, per una o più sedi)
     * risponde con un gruppo/host valido e nessuna metrica - irrilevante
     * per questi test, che verificano solo se il pannello compare o no.
     */
    private function fakeZabbixReachableWithOneHost(): void
    {
        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '1', 'name' => 'gruppo-test']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['hostid' => '10', 'status' => '0']], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });
    }

    public function test_a_customer_with_no_configured_site_shows_the_empty_state(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create(['name' => 'Sede Base']);

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response
            ->assertOk()
            ->assertSee('Nessun servizio di diagnostica configurato per questo cliente')
            ->assertDontSee('Monitoraggio apparato');
    }

    public function test_a_customer_with_no_sites_at_all_shows_the_empty_state(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response->assertOk()->assertSee('non ha ancora nessuna sede registrata', false);
    }

    public function test_a_site_with_zabbix_configured_shows_its_own_panel(): void
    {
        $this->fakeZabbixReachableWithOneHost();
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'https://zabbix.esempio.it/api_jsonrpc.php',
            'zabbix_host_group' => 'gruppo-test',
        ]);

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response->assertOk()->assertSee('Monitoraggio apparato');
    }

    public function test_multiple_sites_render_as_separate_sections(): void
    {
        // Senza questo, "Sede Sud" (solo radius_username, niente Zabbix)
        // risulterebbe "non configurata" comunque: FreeRadiusService
        // richiede anche FREERADIUS_ENABLED=true, disattivo di default.
        config(['freeradius.enabled' => true]);
        $this->fakeZabbixReachableWithOneHost();

        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Nord',
            'zabbix_url' => 'https://zabbix.esempio.it/api_jsonrpc.php',
            'zabbix_host_group' => 'gruppo-nord',
        ]);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Sud',
            'radius_username' => 'sede-sud@zeniith',
        ]);

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response
            ->assertOk()
            ->assertSee('Sede Nord')
            ->assertSee('Sede Sud')
            ->assertSee('Monitoraggio apparato')
            ->assertSee('Sessione attiva');
    }
}
