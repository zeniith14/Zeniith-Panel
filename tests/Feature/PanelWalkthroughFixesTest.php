<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Billing\Models\Invoice;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspProvisioning\Jobs\CreatePppoeUserJob;
use Tests\TestCase;

class PanelWalkthroughFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        $this->root = User::factory()->create(['role' => 'root']);
    }

    public function test_a_failed_provisioning_job_waits_before_the_next_attempt(): void
    {
        // TestCase finge la coda: qui serve quella vera.
        Queue::swap(Queue::getFacadeRoot()->queue);
        config(['queue.default' => 'database']);
        $assignment = SiteAssignment::factory()->create();
        $assignment->update(['ip_assignment_id' => IpAssignment::factory()->create(['connection_type' => 'pppoe'])->id]);
        DB::table('jobs')->delete();
        CreatePppoeUserJob::dispatch($assignment->id);

        $this->artisan('queue:work', ['--once' => true]);

        $this->assertGreaterThanOrEqual(now()->addSeconds(50)->timestamp, (int) DB::table('jobs')->value('available_at'));
    }

    public function test_the_calendar_keeps_the_time_written_on_the_work_order(): void
    {
        WorkOrder::factory()->create(['scheduled_start' => '2026-07-15 09:00', 'scheduled_end' => '2026-07-15 10:00']);

        $events = $this->actingAs($this->root)->get(route('work-orders.calendar'))->viewData('events');

        $this->assertSame(['2026-07-15T09:00:00', '2026-07-15T10:00:00'], [$events[0]['start'], $events[0]['end']]);
    }

    public function test_the_billing_totals_count_only_what_is_still_to_be_paid(): void
    {
        $invoice = Invoice::factory()->for(Customer::factory())->create(['status' => 'unpaid', 'amount' => '73.20', 'due_date' => now()->subMonth()]);
        $invoice->payments()->create(['amount' => '30', 'paid_at' => now()]);

        $response = $this->actingAs($this->root)->get(route('billing.invoices.index'));

        $this->assertSame([43.2, 43.2], [round($response->viewData('totalUnpaid'), 2), round($response->viewData('totalOverdue'), 2)]);
    }
}
