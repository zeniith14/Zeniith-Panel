<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\NavigationCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_cover_work_orders_clients_and_infrastructure(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        Customer::factory()->count(3)->create();
        WorkOrder::factory()->count(2)->create(['status' => 'scheduled']);
        WorkOrder::factory()->create(['status' => 'completed']);

        $counts = app(NavigationCounts::class)->for($root);

        $this->assertSame(3, $counts['workOrders']['total']);
        $this->assertSame(2, $counts['workOrders']['scheduled']);
        $this->assertSame(1, $counts['workOrders']['completed']);
        $this->assertGreaterThanOrEqual(3, $counts['clients']);
        $this->assertSame(0, $counts['infra']['nodes']);
    }

    public function test_the_second_panel_shows_work_order_overviews_with_their_counts(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        WorkOrder::factory()->count(2)->create(['status' => 'in_progress']);

        $html = $this->actingAs($root)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/aria-label="In corso".*?>\s*<span class="truncate">In corso<\/span>\s*<span[^>]*>2<\/span>/s', $html);
        $this->assertStringContainsString(route('work-orders.index', ['status' => 'in_progress']), $html);
    }
}
