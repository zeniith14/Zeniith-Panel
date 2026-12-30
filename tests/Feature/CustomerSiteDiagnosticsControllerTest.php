<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSiteDiagnosticsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_clients_edit_can_configure_a_site(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();

        $response = $this->actingAs($admin)->patch(route('clients.sites.diagnostics.update', [$customer, $site]), [
            'radius_username' => 'gruppo-sede-1',
            'radius_username' => 'sede1@zeniith',
        ]);

        $response->assertRedirect(route('clients.show', $customer));
        $this->assertDatabaseHas('customer_sites', [
            'id' => $site->id,
            'radius_username' => 'gruppo-sede-1',
            'radius_username' => 'sede1@zeniith',
        ]);
    }

    public function test_a_user_without_clients_edit_cannot_configure_a_site(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('clients.view');
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();

        $response = $this->actingAs($user)->patch(route('clients.sites.diagnostics.update', [$customer, $site]), [
            'radius_username' => 'non-autorizzato',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('customer_sites', ['id' => $site->id, 'radius_username' => 'non-autorizzato']);
    }

    public function test_a_site_from_another_customer_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $otherCustomer = Customer::factory()->create();
        $siteOfOtherCustomer = CustomerSite::factory()->for($otherCustomer)->create();

        $response = $this->actingAs($admin)->patch(
            route('clients.sites.diagnostics.update', [$customer, $siteOfOtherCustomer]),
            ['radius_username' => 'tentativo']
        );

        $response->assertNotFound();
    }
}
