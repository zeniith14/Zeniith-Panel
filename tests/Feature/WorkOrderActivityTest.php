<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderActivityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: WorkOrder} */
    private function technicianWithOrder(string ...$permissions): array
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo(['work_orders.view', ...$permissions]);
        $workOrder = WorkOrder::factory()->create(['status' => 'scheduled', 'technician_id' => $user->id, 'assigned_by_id' => $user->id]);

        return [$user, $workOrder];
    }

    public function test_every_work_order_gets_a_unique_progressive_code(): void
    {
        $first = WorkOrder::factory()->create();
        $second = WorkOrder::factory()->create();

        $this->assertMatchesRegularExpression('/^WO-\d{4}-\d{6}$/', $first->fresh()->code);
        $this->assertNotSame($first->fresh()->code, $second->fresh()->code);
    }

    public function test_timer_start_moves_the_order_in_progress_and_stop_accumulates_time(): void
    {
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');

        $this->actingAs($user)->post(route('work-orders.timer.start', $workOrder))->assertRedirect();
        $this->assertSame('in_progress', $workOrder->fresh()->status);

        $this->travel(90)->minutes();
        $this->actingAs($user)->post(route('work-orders.timer.stop', $workOrder))->assertRedirect();

        $this->assertSame(90 * 60, $workOrder->fresh()->workedSeconds());
    }

    public function test_a_user_cannot_run_two_timers_and_cannot_track_closed_orders(): void
    {
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');
        $other = WorkOrder::factory()->create(['status' => 'scheduled', 'technician_id' => $user->id, 'assigned_by_id' => $user->id]);
        $closed = WorkOrder::factory()->create(['status' => 'completed', 'technician_id' => $user->id, 'assigned_by_id' => $user->id]);

        $this->actingAs($user)->post(route('work-orders.timer.start', $workOrder));
        $this->actingAs($user)->post(route('work-orders.timer.start', $other))->assertSessionHasErrors('timer');
        $this->actingAs($user)->post(route('work-orders.timer.start', $closed))->assertSessionHasErrors('timer');
        $this->assertSame(1, WorkOrderTimeEntry::query()->count());
    }

    public function test_manual_hours_are_added_to_the_worked_time(): void
    {
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');

        $this->actingAs($user)->post(route('work-orders.time-entries.store', $workOrder), ['minutes' => 45, 'note' => 'Sopralluogo'])->assertRedirect();
        $this->actingAs($user)->post(route('work-orders.time-entries.store', $workOrder), ['minutes' => 0])->assertSessionHasErrors('minutes');

        $this->assertSame(45 * 60, $workOrder->workedSeconds());
    }

    public function test_notes_keep_a_history_with_multiple_attachments_that_can_be_downloaded(): void
    {
        Storage::fake('local');
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');

        $this->actingAs($user)->post(route('work-orders.notes.store', $workOrder), [
            'body' => 'Sostituito ONT',
            'files' => [UploadedFile::fake()->create('prima.jpg', 20, 'image/jpeg'), UploadedFile::fake()->create('report.pdf', 50, 'application/pdf')],
        ])->assertRedirect();
        $this->actingAs($user)->post(route('work-orders.notes.store', $workOrder), ['body' => 'Test velocità ok'])->assertRedirect();

        $this->assertCount(2, $workOrder->notes);
        $attachment = $workOrder->attachments()->firstOrFail();
        $this->assertCount(2, $workOrder->attachments);
        Storage::disk('local')->assertExists($attachment->path);
        $this->actingAs($user)->get(route('work-orders.attachments.download', [$workOrder, $attachment]))->assertOk();
        $this->actingAs($user)->get(route('work-orders.show', $workOrder))->assertOk()->assertSee('Sostituito ONT')->assertSee($workOrder->code);
    }

    public function test_disallowed_attachment_types_are_rejected(): void
    {
        Storage::fake('local');
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');

        $this->actingAs($user)->post(route('work-orders.notes.store', $workOrder), [
            'body' => 'x', 'files' => [UploadedFile::fake()->create('virus.exe', 10)],
        ])->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('work_order_notes', 0);
    }

    public function test_a_ticket_can_be_linked_and_unlinked(): void
    {
        config(['services.zammad.url' => 'https://zammad.example', 'services.zammad.token' => 't']);
        Http::fake(['zammad.example/api/v1/tickets/55' => Http::response(['id' => 55, 'number' => '260055'])]);
        [$user, $workOrder] = $this->technicianWithOrder('work_orders.log');

        $this->actingAs($user)->post(route('work-orders.ticket.link', $workOrder), ['zammad_ticket_id' => 55])->assertRedirect();
        $this->assertSame('260055', $workOrder->fresh()->zammad_ticket_number);

        $this->actingAs($user)->delete(route('work-orders.ticket.unlink', $workOrder))->assertRedirect();
        $this->assertNull($workOrder->fresh()->zammad_ticket_id);
    }

    public function test_activity_routes_require_permissions_and_visibility(): void
    {
        [$viewer, $workOrder] = $this->technicianWithOrder();
        $stranger = User::factory()->create(['role' => 'user']);
        $stranger->givePermissionTo('work_orders.view', 'work_orders.log');

        $this->actingAs($viewer)->post(route('work-orders.timer.start', $workOrder))->assertForbidden();
        $this->actingAs($viewer)->post(route('work-orders.notes.store', $workOrder), ['body' => 'x'])->assertForbidden();
        $this->actingAs($viewer)->get(route('work-orders.show', $workOrder))->assertOk();
        $this->actingAs($stranger)->get(route('work-orders.show', $workOrder))->assertNotFound();
        $this->actingAs($stranger)->post(route('work-orders.timer.start', $workOrder))->assertNotFound();
        $this->actingAs(User::factory()->create())->get(route('work-orders.show', $workOrder))->assertForbidden();
    }
}
