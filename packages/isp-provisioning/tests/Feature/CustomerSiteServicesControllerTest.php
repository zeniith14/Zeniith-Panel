<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerSiteServicesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_service_permissions_can_create_a_pppoe_service(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('services.view', 'services.manage');
        $site = CustomerSite::factory()->create();
        $plan = ServicePlan::factory()->create();

        $this->actingAs($user)->post(route('customer-services.store', [$site->customer, $site]), [
            'service_plan_id' => $plan->id,
            'connection_type' => 'pppoe',
            'label' => 'Fibra ufficio',
        ])->assertRedirect(route('customer-services.index', [$site->customer, $site]));

        $this->assertDatabaseHas('site_assignments', ['customer_site_id' => $site->id, 'label' => 'Fibra ufficio']);
        $this->assertDatabaseHas('provisioning_status_histories', ['to_status' => 'pending']);
    }

    public function test_user_without_service_permission_cannot_create_a_service(): void
    {
        $site = CustomerSite::factory()->create();
        $plan = ServicePlan::factory()->create();

        $this->actingAs(User::factory()->create())->post(route('customer-services.store', [$site->customer, $site]), [
            'service_plan_id' => $plan->id,
            'connection_type' => 'pppoe',
        ])->assertForbidden();
    }

    public function test_services_page_renders_with_incomplete_legacy_data(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('services.view', 'services.manage', 'services.credentials_view', 'documents.view');
        $site = CustomerSite::factory()->create();
        $withoutPlan = SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'service_plan_id' => null, 'ip_assignment_id' => null]);
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id, 'site_assignment_id' => $withoutPlan->id, 'ip_address_id' => null, 'connection_type' => 'pppoe']);
        $withoutPlan->update(['ip_assignment_id' => $ip->id]);

        $this->actingAs($user)->get(route('customer-services.index', [$site->customer, $site]))
            ->assertOk()->assertSee('Contratti')->assertSee('Vedi credenziali PPPoE');
    }
}
