<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Services\Documents\ContractGeneratorService;
use App\Support\Documents\ContractGenerationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WorkOrderListAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function root(): User
    {
        return User::factory()->create(['role' => 'root']);
    }

    private function make(string $title, array $attributes = [], ?CustomerSite $site = null): WorkOrder
    {
        return WorkOrder::factory()->for($site ?? CustomerSite::factory()->create(), 'site')->create([
            'title' => $title, 'status' => 'scheduled', 'priority' => 'medium',
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHours(2), ...$attributes,
        ]);
    }

    public function test_kpis_are_computed_on_the_server_within_the_users_perimeter(): void
    {
        $this->make('A', ['status' => 'scheduled']);
        $this->make('B', ['status' => 'in_progress', 'priority' => 'urgent']);
        $this->make('C', ['status' => 'scheduled', 'scheduled_start' => now()->subDays(2), 'scheduled_end' => now()->subDay()]);
        $this->make('D', ['status' => 'completed']);
        $this->make('E', ['status' => 'cancelled']);

        $this->actingAs($this->root())->get(route('work-orders.index'))->assertOk()
            ->assertViewHas('kpis', fn (array $k) => $k === ['total' => 5, 'scheduled' => 2, 'in_progress' => 1, 'overdue' => 1, 'urgent' => 1, 'completed' => 1]);
    }

    public function test_kpis_and_filters_never_expose_work_orders_outside_the_visibility_scope(): void
    {
        $tech = User::factory()->create(['role' => 'user']);
        $tech->givePermissionTo('work_orders.view');
        $this->make('Mio', ['technician_id' => $tech->id, 'assigned_by_id' => $tech->id]);
        $this->make('Altrui', ['status' => 'in_progress']);

        $this->actingAs($tech)->get(route('work-orders.index'))
            ->assertViewHas('kpis', fn (array $k) => $k['total'] === 1 && $k['in_progress'] === 0)
            ->assertSee('Mio')->assertDontSee('Altrui');
        $this->actingAs($tech)->get(route('work-orders.index', ['status' => 'in_progress']))->assertDontSee('Altrui');
    }

    public function test_server_side_filters_narrow_the_whole_dataset_not_just_the_page(): void
    {
        $customer = Customer::factory()->create(['name' => 'Cliente Zyverde']);
        $site = CustomerSite::factory()->for($customer)->create(['name' => 'Sede Nord']);
        $tech = User::factory()->create(['name' => 'Tecnico Zyrossi']);
        // Nomi impossibili per Faker: un cognome comune comparirebbe a volte
        // anche negli altri 30 interventi casuali.
        $this->make('Installazione fibra', ['priority' => 'high', 'technician_id' => $tech->id], $site);
        foreach (range(1, 30) as $i) {
            $this->make("Altro intervento {$i}");
        }
        $root = $this->root();

        $ids = fn (array $query) => $this->actingAs($root)->get(route('work-orders.index', $query))->assertOk()->viewData('workOrders')->pluck('title')->all();

        $this->assertSame(['Installazione fibra'], $ids(['q' => 'fibra']));
        $this->assertSame(['Installazione fibra'], $ids(['q' => 'Zyverde']));
        $this->assertSame(['Installazione fibra'], $ids(['q' => 'Sede Nord']));
        $this->assertSame(['Installazione fibra'], $ids(['q' => 'Zyrossi']));
        $this->assertSame(['Installazione fibra'], $ids(['technician_id' => $tech->id]));
        $this->assertSame(['Installazione fibra'], $ids(['customer_id' => $customer->id]));
        $this->assertSame(['Installazione fibra'], $ids(['priority' => 'high']));
        $this->assertSame([], $ids(['q' => 'inesistente']));
        $this->actingAs($root)->get(route('work-orders.index', ['status' => 'bogus']))->assertSessionHasErrors('status');
        $this->actingAs($root)->get(route('work-orders.index', ['from' => '2026-05-10', 'to' => '2026-05-01']))->assertSessionHasErrors('to');
    }

    public function test_date_range_and_overdue_filters(): void
    {
        $this->make('Passato in ritardo', ['scheduled_start' => now()->subDays(3), 'scheduled_end' => now()->subDays(2)]);
        $this->make('Futuro', ['scheduled_start' => now()->addDays(10), 'scheduled_end' => now()->addDays(10)->addHour()]);
        $root = $this->root();

        $titles = fn (array $query) => $this->actingAs($root)->get(route('work-orders.index', $query))->viewData('workOrders')->pluck('title')->all();

        $this->assertSame(['Passato in ritardo'], $titles(['overdue' => 1]));
        $this->assertSame(['Futuro'], $titles(['from' => now()->addDays(5)->toDateString()]));
        $this->assertSame(['Passato in ritardo'], $titles(['to' => now()->subDay()->toDateString()]));
    }

    public function test_columns_are_sortable_and_default_order_keeps_urgent_first(): void
    {
        $siteB = CustomerSite::factory()->for(Customer::factory()->create(['name' => 'Beta']))->create();
        $siteA = CustomerSite::factory()->for(Customer::factory()->create(['name' => 'Alfa']))->create();
        $this->make('Uno', ['priority' => 'low'], $siteB);
        $this->make('Due', ['priority' => 'urgent'], $siteA);
        $root = $this->root();

        $titles = fn (array $query) => $this->actingAs($root)->get(route('work-orders.index', $query))->viewData('workOrders')->pluck('title')->all();

        $this->assertSame(['Due', 'Uno'], $titles([]));
        $this->assertSame(['Due', 'Uno'], $titles(['sort' => 'customer', 'dir' => 'asc']));
        $this->assertSame(['Uno', 'Due'], $titles(['sort' => 'customer', 'dir' => 'desc']));
        $this->assertSame(['Uno', 'Due'], $titles(['sort' => 'priority', 'dir' => 'desc']));
        $this->assertSame(['Due', 'Uno'], $titles(['sort' => 'title', 'dir' => 'asc']));
        $this->assertSame(['Uno', 'Due'], $titles(['sort' => 'code', 'dir' => 'asc']));
        $this->actingAs($root)->get(route('work-orders.index', ['sort' => 'password']))->assertSessionHasErrors('sort');
    }

    public function test_row_icons_follow_permissions_and_timer_state(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('work_orders.view', 'work_orders.log', 'work_orders.move_status');
        $workOrder = $this->make('Mio', ['technician_id' => $user->id, 'assigned_by_id' => $user->id]);

        $page = $this->actingAs($user)->get(route('work-orders.index'))->assertOk();
        $page->assertSee('Dettaglio, note e cronologia')->assertSee('Segna in corso')->assertSee('Avvia timer')
            ->assertDontSee('Segna completato')->assertDontSee('Assegna / Modifica');

        $this->actingAs($user)->post(route('work-orders.timer.start', $workOrder));
        $this->actingAs($user)->get(route('work-orders.index'))->assertSee('Ferma timer')->assertSee('timer attivo')->assertDontSee('Avvia timer');
    }

    public function test_worked_time_is_shown_per_row(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('work_orders.view', 'work_orders.log');
        $workOrder = $this->make('Con tempo', ['technician_id' => $user->id, 'assigned_by_id' => $user->id]);
        $this->actingAs($user)->post(route('work-orders.time-entries.store', $workOrder), ['minutes' => 95]);

        $this->actingAs($user)->get(route('work-orders.index'))->assertSee('1h 35m');
    }

    public function test_every_action_is_written_to_the_audit_log_with_the_actor(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'user', 'name' => 'Luca']);
        $user->givePermissionTo('work_orders.view', 'work_orders.assign', 'work_orders.move_status', 'work_orders.log');
        $site = CustomerSite::factory()->create();

        $this->actingAs($user)->post(route('work-orders.store'), [
            'customer_site_id' => $site->id, 'title' => 'Installazione', 'priority' => 'medium', 'status' => 'scheduled',
            'scheduled_start' => now()->addDay()->format('Y-m-d\TH:i'), 'scheduled_end' => now()->addDay()->addHours(2)->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $workOrder = WorkOrder::query()->where('title', 'Installazione')->firstOrFail();

        $this->actingAs($user)->patch(route('work-orders.update', $workOrder), [
            'customer_site_id' => $site->id, 'title' => 'Installazione fibra', 'priority' => 'high', 'status' => 'scheduled',
            'scheduled_start' => $workOrder->scheduled_start->format('Y-m-d\TH:i'), 'scheduled_end' => $workOrder->scheduled_end->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $this->actingAs($user)->post(route('work-orders.timer.start', $workOrder));
        $this->travel(30)->minutes();
        $this->actingAs($user)->post(route('work-orders.timer.stop', $workOrder));
        $this->actingAs($user)->post(route('work-orders.time-entries.store', $workOrder), ['minutes' => 20, 'note' => 'Cablaggio']);
        $this->actingAs($user)->post(route('work-orders.notes.store', $workOrder), ['body' => 'Fatto']);
        $this->actingAs($user)->patch(route('work-orders.update-status', $workOrder), ['status' => 'cancelled']);

        $logs = WorkOrderLog::query()->where('work_order_id', $workOrder->id)->orderBy('id')->get();
        $this->assertSame(
            ['created', 'updated', 'status_changed', 'timer_started', 'timer_stopped', 'time_logged', 'note_added', 'status_changed'],
            $logs->pluck('action')->all(),
        );
        $this->assertTrue($logs->every(fn (WorkOrderLog $log) => $log->user_id === $user->id));
        $this->assertSame(['title', 'priority'], array_keys($logs[1]->meta['changes']));
        $this->assertSame('Installazione', $logs[1]->meta['changes']['title']['from']);
        $this->assertSame('Installazione fibra', $logs[1]->meta['changes']['title']['to']);
        $this->assertSame(30, $logs[4]->meta['minutes']);
        $this->assertSame('cancelled', $logs[7]->meta['to']);
    }

    public function test_a_no_change_update_does_not_write_a_log_entry(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $workOrder = $this->make('Uguale');

        $this->actingAs($user)->patch(route('work-orders.update', $workOrder), [
            'customer_site_id' => $workOrder->customer_site_id, 'title' => 'Uguale', 'priority' => 'medium',
            'scheduled_start' => $workOrder->scheduled_start->format('Y-m-d\TH:i'), 'scheduled_end' => $workOrder->scheduled_end->format('Y-m-d\TH:i'),
            'technician_id' => $workOrder->technician_id, 'description' => $workOrder->description,
        ])->assertRedirect();

        $this->assertSame(0, WorkOrderLog::query()->where('action', 'updated')->count());
    }

    public function test_the_detail_page_shows_the_history_status_actions_and_linked_contracts(): void
    {
        Storage::fake('local');
        $driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-workorder-contract-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $driveRoot]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($driveRoot));

        $user = User::factory()->create(['role' => 'user', 'name' => 'Marta']);
        $user->givePermissionTo('work_orders.view', 'work_orders.move_status', 'work_orders.log', 'documents.view', 'documents.create');
        $site = CustomerSite::factory()->create();
        $workOrder = $this->make('Con contratto', ['technician_id' => $user->id, 'assigned_by_id' => $user->id, 'status' => 'in_progress'], $site);
        $assignment = SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'service_plan_id' => ServicePlan::factory()->create()->id]);
        app(ContractGeneratorService::class)->generate(new ContractGenerationRequest(DocumentTemplate::factory()->create(), $assignment, $user, $workOrder));

        $this->assertDatabaseHas('work_order_logs', ['work_order_id' => $workOrder->id, 'action' => 'contract_generated']);

        $this->actingAs($user)->get(route('work-orders.show', $workOrder))->assertOk()
            ->assertSee('Cronologia')->assertSee('Contratto generato')->assertSee('Marta')
            ->assertSee('Documenti collegati')->assertSee('Rimetti in pianificazione')->assertSee('Annulla ordine')
            ->assertDontSee('Segna completato');
    }

    public function test_status_actions_on_the_detail_page_respect_the_complete_permission(): void
    {
        $closer = User::factory()->create(['role' => 'user']);
        $closer->givePermissionTo('work_orders.view', 'work_orders.complete');
        $workOrder = $this->make('Da chiudere', ['technician_id' => $closer->id, 'assigned_by_id' => $closer->id, 'status' => 'in_progress']);

        $this->actingAs($closer)->get(route('work-orders.show', $workOrder))->assertSee('Segna completato')->assertDontSee('Annulla ordine');
    }
}
