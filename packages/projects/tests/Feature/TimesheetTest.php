<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Billing\Models\Invoice;
use Modules\Projects\Models\Project;
use Modules\Projects\Models\TimeEntry;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TimesheetTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = User::factory()->create(['role' => 'root']);
        $this->actingAs($this->root);
        $this->project = Project::factory()->create(['customer_id' => Customer::factory()->create()->id, 'hourly_rate' => '50']);
    }

    private function log(string $hours, array $extra = [])
    {
        return $this->post(route('timesheets.store'), [
            'target' => "{$this->project->id}:", 'worked_on' => '2026-12-29', 'hours' => $hours, 'billable' => '1', ...$extra,
        ]);
    }

    private function seller(): User
    {
        Permission::findOrCreate('timesheets.view', 'web');

        return tap(User::factory()->create())->givePermissionTo('timesheets.view');
    }

    public function test_hours_show_in_the_week_and_a_day_holds_at_most_24(): void
    {
        $this->log('7.5')->assertSessionHasNoErrors();
        $this->log('17')->assertSessionHasErrors('hours');
        $this->log('1', ['target' => '999:'])->assertSessionHasErrors('project');

        // Il 29/12/2026 è un martedì: sta nella settimana del 28, fino a domenica 3 gennaio.
        $this->log('2', ['worked_on' => '2027-01-03'])->assertSessionHasNoErrors();
        $this->get(route('timesheets.index', ['week' => '2026-12-31']))->assertOk()->assertSee('9,5');
        $this->get(route('timesheets.report', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertSee('7,5');
    }

    public function test_a_person_sees_and_changes_only_their_own_hours(): void
    {
        $this->log('3');
        $entry = TimeEntry::query()->sole();

        $this->actingAs($this->seller());
        $this->get(route('timesheets.index', ['user' => $this->root->id]))->assertNotFound();
        $this->delete(route('timesheets.destroy', $entry))->assertForbidden();
        $this->get(route('timesheets.report', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertDontSee($this->root->name);
        $this->post(route('timesheets.invoice', $this->project))->assertForbidden();
    }

    public function test_billable_hours_are_invoiced_once_and_then_locked(): void
    {
        $this->log('2');
        $this->log('1.5');
        $this->log('4', ['billable' => '0']);

        $this->post(route('timesheets.invoice', $this->project))->assertSessionHasNoErrors();
        $this->assertSame('213.50', (string) Invoice::query()->sole()->amount);
        $this->post(route('timesheets.invoice', $this->project))->assertSessionHasErrors('invoice');

        $billed = TimeEntry::query()->whereNotNull('invoice_id')->firstOrFail();
        $this->delete(route('timesheets.destroy', $billed))->assertForbidden();
        $this->delete(route('projects.destroy', $this->project))->assertSessionHasErrors('project');

        Invoice::query()->sole()->delete();
        $this->post(route('timesheets.invoice', $this->project))->assertSessionHasNoErrors();
    }

    public function test_the_timer_becomes_a_row_rounded_to_the_quarter_hour(): void
    {
        $this->travelTo('2026-12-29 09:00');
        $start = fn () => $this->post(route('timesheets.timer.start'), ['target' => "{$this->project->id}:", 'description' => 'Sopralluogo']);
        $start()->assertSessionHasNoErrors();
        $start()->assertSessionHasErrors('timer');
        $this->get(route('timesheets.index'))->assertOk()->assertSee('Cronometro acceso dalle');

        $this->travelTo('2026-12-29 10:20');
        $this->post(route('timesheets.timer.stop'))->assertSessionHasNoErrors();
        $this->assertSame(['1.50', 'Sopralluogo'], [TimeEntry::query()->sole()->hours, TimeEntry::query()->sole()->description]);
        $this->post(route('timesheets.timer.stop'))->assertNotFound();
    }

    public function test_hours_spent_on_work_orders_appear_in_the_same_week(): void
    {
        $technician = $this->seller();
        WorkOrder::factory()->create([
            'code' => 'WO-PROVA', 'technician_id' => $technician->id,
            'operation_started_at' => '2026-12-29 08:00', 'operation_closed_at' => '2026-12-29 10:30',
        ]);

        $this->actingAs($technician)->get(route('timesheets.index', ['week' => '2026-12-29']))
            ->assertOk()->assertSee('Interventi della settimana: 2,5 h')->assertSee('WO-PROVA');
        $this->actingAs($this->root)->get(route('timesheets.report', ['from' => '2026-12-01', 'to' => '2026-12-31']))
            ->assertSee('Ore sugli interventi')->assertSee($technician->name);
    }
}
