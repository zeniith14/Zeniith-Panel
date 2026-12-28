<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Models\Invoice;
use Modules\CrmPipeline\Models\Lead;
use Tests\TestCase;

class AnalyticsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_mrr_by_plan(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $plan = ServicePlan::factory()->create(['name' => 'Fibra 1000', 'monthly_price' => 50]);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->create(['customer_id' => $customer->id]);
        SiteAssignment::factory()->create([
            'customer_site_id' => $site->id,
            'service_plan_id' => $plan->id,
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('analytics.index'))
            ->assertOk()
            ->assertSee('Fibra 1000')
            ->assertSee('€ 50');
    }

    public function test_dashboard_shows_billing_and_pipeline_sections_when_plugins_present(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        Invoice::factory()->create(['amount' => 200]);
        Lead::factory()->create(['stage' => 'won']);
        Lead::factory()->create(['stage' => 'lost']);

        $this->actingAs($admin)
            ->get(route('analytics.index'))
            ->assertOk()
            ->assertSee('Fatturato vs incassato')
            ->assertSee('Pipeline commerciale')
            ->assertSee('50%');
    }
}
