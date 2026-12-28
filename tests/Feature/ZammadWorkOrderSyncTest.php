<?php

namespace Tests\Feature;

use App\Jobs\CreateZammadTicketForWorkOrderJob;
use App\Jobs\PushWorkOrderToZammadJob;
use App\Jobs\SyncWorkOrderFromZammadJob;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ZammadWorkOrderSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ZammadWorkOrderSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zammad.url' => 'https://zammad.test',
            'services.zammad.token' => 'secret',
            'services.zammad.webhook_token' => 'hook-secret',
        ]);
    }

    private function push(WorkOrder $workOrder): void
    {
        (new PushWorkOrderToZammadJob($workOrder->id))->handle(app(ZammadWorkOrderSync::class));
    }

    private function pull(int $ticketId): void
    {
        (new SyncWorkOrderFromZammadJob($ticketId))->handle(app(ZammadWorkOrderSync::class));
    }

    /** @param array<string, mixed> $overrides */
    private function ticket(array $overrides = []): array
    {
        return [
            'id' => 42,
            'number' => '20042',
            'title' => 'Internet lento',
            'state' => 'new',
            'group' => 'Operatori::Supporto Tecnico',
            'owner_id' => 1,
            'organization_id' => 7,
            'modalita_intervento' => ['Sul posto'],
            'created_at' => '2026-09-30T08:00:00Z',
            ...$overrides,
        ];
    }

    public function test_a_new_ticket_creates_a_work_order_for_the_mapped_customer(): void
    {
        $customer = Customer::factory()->create(['zammad_organization_id' => 7]);
        $site = CustomerSite::factory()->for($customer)->create();
        Http::fake(['zammad.test/api/v1/tickets/42*' => Http::response($this->ticket())]);
        Queue::fake();

        $this->postJson('/api/zammad/webhook', ['ticket_id' => 42], ['Authorization' => 'Bearer hook-secret'])
            ->assertAccepted();
        Queue::assertPushed(SyncWorkOrderFromZammadJob::class, fn ($job) => $job->ticketId === 42);
        $this->pull(42);

        $workOrder = WorkOrder::query()->where('zammad_ticket_id', 42)->firstOrFail();
        $this->assertSame($site->id, $workOrder->customer_site_id);
        $this->assertSame('new', $workOrder->zammad_state);
        $this->assertSame('scheduled', $workOrder->status);
        $this->assertSame('Sul posto', $workOrder->intervention_mode);
        $this->assertSame('Operatori::Supporto Tecnico', $workOrder->zammad_group);
        $this->assertNotNull($workOrder->code);
    }

    public function test_a_ticket_without_a_known_customer_still_creates_a_work_order(): void
    {
        Http::fake(['zammad.test/api/v1/tickets/42*' => Http::response($this->ticket(['organization_id' => 999]))]);

        $this->pull(42);

        $workOrder = WorkOrder::query()->where('zammad_ticket_id', 42)->firstOrFail();
        $this->assertNull($workOrder->customer_site_id);
    }

    public function test_closing_and_cancelling_a_ticket_updates_the_work_order(): void
    {
        Http::fake(['zammad.test/api/v1/tickets/42*' => Http::sequence()
            ->push($this->ticket(['state' => 'In lavorazione']))
            ->push($this->ticket(['state' => 'closed']))
            ->push($this->ticket(['state' => 'annullato']))]);

        $this->pull(42);
        $this->assertSame('in_progress', WorkOrder::firstWhere('zammad_ticket_id', 42)->status);

        $this->pull(42);
        $this->assertSame('completed', WorkOrder::firstWhere('zammad_ticket_id', 42)->status);

        $this->pull(42);
        $this->assertSame('cancelled', WorkOrder::firstWhere('zammad_ticket_id', 42)->status);
        $this->assertSame(1, WorkOrder::query()->where('zammad_ticket_id', 42)->count());
    }

    public function test_a_change_arriving_from_zammad_is_not_sent_back(): void
    {
        Http::fake(['zammad.test/api/v1/tickets/42*' => Http::sequence()
            ->push($this->ticket())
            ->push($this->ticket(['state' => 'closed']))]);
        $this->pull(42);
        Queue::fake();

        $this->pull(42);

        Queue::assertNotPushed(PushWorkOrderToZammadJob::class);
    }

    public function test_changing_the_status_in_the_panel_updates_the_ticket_state(): void
    {
        $workOrder = WorkOrder::factory()->create(['zammad_ticket_id' => 42, 'status' => 'scheduled', 'zammad_state' => 'open']);
        Http::fake([
            'zammad.test/api/v1/tickets/42*' => Http::sequence()
                ->push($this->ticket(['state' => 'open']))
                ->push($this->ticket(['state' => 'In lavorazione'])),
        ]);

        Queue::fake();
        $workOrder->update(['status' => 'in_progress']);
        Queue::assertPushed(PushWorkOrderToZammadJob::class);
        $this->push($workOrder);

        $this->assertSame('In lavorazione', $workOrder->fresh()->zammad_state);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/tickets/42')
            && $request['state'] === 'In lavorazione');
    }

    public function test_the_ticket_owner_without_a_user_is_remembered_and_assigned_when_the_user_is_created(): void
    {
        Http::fake([
            'zammad.test/api/v1/tickets/42*' => Http::response($this->ticket(['owner_id' => 5])),
            'zammad.test/api/v1/users/5' => Http::response(['id' => 5, 'firstname' => 'Mario', 'lastname' => 'Rossi', 'email' => 'Mario@zeniith.test']),
        ]);

        $this->pull(42);

        $workOrder = WorkOrder::firstWhere('zammad_ticket_id', 42);
        $this->assertNull($workOrder->technician_id);
        $this->assertSame('Mario Rossi', $workOrder->zammad_owner_name);

        $user = User::factory()->create(['email' => 'mario@zeniith.test']);

        $workOrder->refresh();
        $this->assertSame($user->id, $workOrder->technician_id);
        $this->assertNull($workOrder->zammad_owner_email);
    }

    public function test_assigning_a_technician_creates_the_zammad_user_when_missing(): void
    {
        $technician = User::factory()->create(['name' => 'Anna Verdi', 'email' => 'anna@zeniith.test']);
        $workOrder = WorkOrder::factory()->create(['zammad_ticket_id' => 42, 'status' => 'scheduled', 'zammad_state' => 'open']);
        Http::fake([
            'zammad.test/api/v1/tickets/42*' => Http::sequence()
                ->push($this->ticket(['state' => 'open', 'group_id' => 2]))
                ->push($this->ticket()),
            'zammad.test/api/v1/users/search*' => Http::response([]),
            'zammad.test/api/v1/users' => Http::response(['id' => 9]),
        ]);

        Queue::fake();
        $workOrder->update(['technician_id' => $technician->id]);
        Queue::assertPushed(PushWorkOrderToZammadJob::class);
        $this->push($workOrder);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/users')
            && $request['email'] === 'anna@zeniith.test'
            && $request['firstname'] === 'Anna');
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['owner_id'] === 9);
    }

    public function test_the_webhook_requires_the_token(): void
    {
        Queue::fake();

        $this->postJson('/api/zammad/webhook', ['ticket_id' => 42])->assertUnauthorized();
        Queue::assertNothingPushed();
    }

    public function test_a_work_order_created_by_hand_opens_its_ticket_on_zammad(): void
    {
        $customer = Customer::factory()->create(['zammad_organization_id' => 7, 'email' => 'cliente@example.test']);
        $site = CustomerSite::factory()->for($customer)->create();
        Http::fake([
            'zammad.test/api/v1/organizations/7' => Http::response(['id' => 7, 'member_ids' => [11]]),
            'zammad.test/api/v1/users/11' => Http::response(['id' => 11, 'active' => true]),
            'zammad.test/api/v1/tickets' => Http::response(['id' => 55, 'number' => '20055']),
            'zammad.test/api/v1/*' => Http::response(['id' => 7]),
        ]);
        Queue::fake();

        $workOrder = WorkOrder::factory()->for($site, 'site')->create(['title' => 'Sostituzione router', 'status' => 'scheduled']);
        Queue::assertPushed(CreateZammadTicketForWorkOrderJob::class);

        (new CreateZammadTicketForWorkOrderJob($workOrder->id))->handle(app(ZammadWorkOrderSync::class));

        $workOrder->refresh();
        $this->assertSame(55, $workOrder->zammad_ticket_id);
        $this->assertSame('open', $workOrder->zammad_state);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/tickets')
            && $request['customer_id'] === 11
            && $request['title'] === 'Sostituzione router');
    }

    public function test_a_work_order_from_zammad_does_not_open_another_ticket(): void
    {
        Http::fake(['zammad.test/api/v1/tickets/42*' => Http::response($this->ticket())]);
        Queue::fake();

        $this->pull(42);

        Queue::assertNotPushed(CreateZammadTicketForWorkOrderJob::class);
    }

    public function test_the_zammad_state_can_be_changed_and_a_closed_order_reopened_from_the_panel(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $workOrder = WorkOrder::factory()->create(['status' => 'completed', 'zammad_state' => 'closed', 'zammad_ticket_id' => 42]);
        Queue::fake();

        $this->actingAs($root)->patch(route('work-orders.update-zammad-state', $workOrder), ['zammad_state' => 'In lavorazione'])
            ->assertRedirect();

        $workOrder->refresh();
        $this->assertSame('In lavorazione', $workOrder->zammad_state);
        $this->assertSame('in_progress', $workOrder->status);
        Queue::assertPushed(PushWorkOrderToZammadJob::class);

        $this->actingAs($root)->patch(route('work-orders.update-zammad-state', $workOrder), ['zammad_state' => 'inventato'])
            ->assertSessionHasErrors('zammad_state');
    }

    public function test_a_user_without_permissions_cannot_change_the_zammad_state(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $workOrder = WorkOrder::factory()->create(['technician_id' => $user->id]);

        $this->actingAs($user)->patch(route('work-orders.update-zammad-state', $workOrder), ['zammad_state' => 'closed'])
            ->assertForbidden();
    }
}
