<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderListService;
use App\Support\LocalDate;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Models\Invoice;
use Modules\Sales\Models\PriceList;
use Modules\Subscriptions\Models\Subscription;
use Tests\TestCase;

/** In Italia è già il 29, in UTC è ancora il 28. */
class LocalTodayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Rome']);
        $this->travelTo('2026-12-28 23:30:00');
    }

    public function test_today_is_the_calendar_day_of_the_display_timezone(): void
    {
        $this->assertSame('2026-12-29 00:00:00 UTC', LocalDate::today()->format('Y-m-d H:i:s T'));
    }

    public function test_an_invoice_is_overdue_from_the_day_after_its_due_date(): void
    {
        $customer = Customer::factory()->create();
        $dueYesterday = Invoice::factory()->for($customer)->create(['status' => 'unpaid', 'due_date' => '2026-12-28']);
        $dueToday = Invoice::factory()->for($customer)->create(['status' => 'unpaid', 'due_date' => '2026-12-29']);

        $this->assertTrue($dueYesterday->isOverdue());
        $this->assertFalse($dueToday->isOverdue());
    }

    public function test_a_price_list_starting_today_is_already_valid(): void
    {
        $list = PriceList::factory()->create(['valid_from' => '2026-12-29', 'valid_to' => null, 'is_active' => true]);

        $this->assertTrue(PriceList::query()->current()->whereKey($list->id)->exists());
    }

    public function test_a_subscription_due_today_is_renewed(): void
    {
        $subscription = Subscription::factory()->priced('10')->create([
            'start_date' => '2026-12-29', 'next_billing_date' => '2026-12-29', 'billing_anchor_day' => 29,
        ]);

        $this->artisan('subscriptions:renew', ['--sync' => true])->assertSuccessful();

        $this->assertSame(1, $subscription->renewals()->count());
    }

    public function test_a_work_order_is_late_from_the_time_written_on_it(): void
    {
        // Le 10:30 in Italia (ora legale): la pianificazione e' scritta in ora italiana.
        $this->travelTo('2026-07-15 08:30:00');
        $this->seed(PermissionSeeder::class);
        $user = User::factory()->create(['role' => 'root']);
        $late = WorkOrder::factory()->create(['status' => 'scheduled', 'scheduled_start' => '2026-07-15 09:00', 'scheduled_end' => '2026-07-15 10:00']);
        WorkOrder::factory()->create(['status' => 'scheduled', 'scheduled_start' => '2026-07-15 10:00', 'scheduled_end' => '2026-07-15 11:00']);
        $orders = app(WorkOrderListService::class);

        $this->assertSame([$late->id], $orders->query($user, ['overdue' => true])->pluck('id')->all());
        $this->assertSame(1, $orders->kpis($user, [])['overdue']);
    }
}
