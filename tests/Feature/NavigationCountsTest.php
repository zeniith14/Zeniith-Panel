<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\NavigationCounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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

    public function test_tickets_are_counted_from_the_local_cache_without_calling_zammad(): void
    {
        Http::fake();
        $root = User::factory()->create(['role' => 'root']);
        Cache::put('zammad.cache.tickets.1', ['data' => [
            ['id' => 1, 'state_id' => 2],
            ['id' => 2, 'state_id' => 2],
            ['id' => 3, 'state_id' => 4],
        ], 'fetched_at' => now()->toIso8601String()], 600);
        Cache::put('zammad.cache.metadata', ['data' => [
            'states' => [['id' => 2, 'name' => 'open'], ['id' => 4, 'name' => 'closed']],
        ], 'fetched_at' => now()->toIso8601String()], 600);

        $tickets = app(NavigationCounts::class)->for($root)['tickets'];

        $this->assertSame(3, $tickets['total']);
        $this->assertSame(['name' => 'Open', 'count' => 2], $tickets['states'][2]);
        $this->assertSame(['name' => 'Closed', 'count' => 1], $tickets['states'][4]);
        Http::assertNothingSent();
    }

    public function test_tickets_counts_are_null_when_nothing_is_cached(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->assertNull(app(NavigationCounts::class)->for($root)['tickets']);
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
