<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagnosticsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_with_no_configured_site_shows_the_empty_state(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create(['name' => 'Sede Base']);

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response
            ->assertOk()
            ->assertSee('Nessun servizio di diagnostica configurato per questo cliente')
            ->assertDontSee('Sessione attiva');
    }

    public function test_a_customer_with_no_sites_at_all_shows_the_empty_state(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->get(route('diagnostics.show', $customer));

        $response->assertOk()->assertSee('non ha ancora nessuna sede registrata', false);
    }

    public function test_multiple_sites_render_as_separate_sections(): void
    {
        config(['freeradius.enabled' => true]);

        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Nord',
            'radius_username' => 'sede-nord@zeniith',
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
            ->assertSee('Sessione attiva');
    }
}
