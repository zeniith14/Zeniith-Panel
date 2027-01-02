<?php

namespace Modules\Helpdesk\Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Helpdesk\Mail\TicketReplyMail;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TicketsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00', 'Europe/Rome')); // lunedì
    }

    public function test_opening_a_ticket_sets_number_stage_team_and_deadlines(): void
    {
        $customer = Customer::factory()->create(['email' => 'uno@example.com; due@example.com']);
        $this->actingAs($this->root());

        $ticket = $this->postJson(route('tickets.store'), ['title' => 'Internet lento', 'customer_id' => $customer->id, 'priority' => 'high'])
            ->assertOk()
            ->assertJsonPath('ticket.contact_email', 'uno@example.com')
            ->json('ticket');

        $this->assertSame('TK-2027-0001', $ticket['number']);
        $this->assertSame(Stage::first('open')->id, $ticket['stage_id']);
        $this->assertSame('Assistenza', Team::query()->find($ticket['team_id'])->name);
        $this->assertLocal('2027-01-11 12:00', $ticket['sla']['first_response']['due_at']);
        $this->assertLocal('2027-01-12 10:00', $ticket['sla']['resolution']['due_at']);
    }

    public function test_the_number_can_be_corrected_but_not_duplicated(): void
    {
        $this->actingAs($this->root());
        $first = $this->open();
        $second = $this->open();

        $this->patchJson(route('tickets.update', $second), ['number' => 'TK-2027-0001'])->assertJsonValidationErrors('number');
        $this->patchJson(route('tickets.update', $second), ['number' => ''])->assertJsonValidationErrors('number');
        $this->patchJson(route('tickets.update', $first), ['number' => 'TK-2027-0003'])
            ->assertOk()->assertJsonPath('ticket.number', 'TK-2027-0003');

        // Il prossimo ticket salta il numero scritto a mano.
        $this->assertSame('TK-2027-0004', Ticket::query()->find($this->open())->number);
        $this->assertDatabaseHas('helpdesk_messages', ['ticket_id' => $first, 'body' => 'Numero: TK-2027-0001 → TK-2027-0003']);
    }

    public function test_waiting_pauses_the_resolution_deadline(): void
    {
        $this->actingAs($this->root());
        $id = $this->open(['priority' => 'urgent']); // risoluzione alle 14

        $this->travelLocal('2027-01-11 11:00');
        $this->move($id, 'waiting')->assertJsonPath('ticket.sla.resolution.paused', true);

        $this->travelLocal('2027-01-12 10:00'); // 7 + 1 ore lavorative in attesa
        $ticket = $this->move($id, 'open')->assertJsonPath('ticket.sla.resolution.late', false)->json('ticket');

        $this->assertLocal('2027-01-12 13:00', $ticket['sla']['resolution']['due_at']);
    }

    public function test_changing_priority_recalculates_from_the_opening_time(): void
    {
        $this->actingAs($this->root());
        $id = $this->open(['priority' => 'low']);

        $this->travelLocal('2027-01-11 13:00');
        $ticket = $this->patchJson(route('tickets.update', $id), ['priority' => 'urgent'])->assertOk()->json('ticket');

        $this->assertLocal('2027-01-11 14:00', $ticket['sla']['resolution']['due_at']);
        $this->assertTrue($ticket['sla']['first_response']['late']);
    }

    public function test_a_reply_counts_as_first_response_but_a_note_does_not(): void
    {
        $this->actingAs($this->root());
        $id = $this->open();

        $this->postJson(route('tickets.messages.store', $id), ['kind' => 'note', 'body' => 'Solo per noi', 'minutes' => 10])
            ->assertJsonPath('ticket.sla.first_response.done_at', null)
            ->assertJsonPath('ticket.logged_minutes', 10);
        $this->postJson(route('tickets.messages.store', $id), ['kind' => 'reply', 'body' => 'Ci stiamo lavorando'])->assertOk();

        $this->assertNotNull(Ticket::query()->find($id)->first_responded_at);
    }

    public function test_only_replies_are_emailed_with_their_attachments(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->actingAs($this->root());
        $id = $this->open(['contact_email' => 'cliente@example.com']);

        $this->post(route('tickets.messages.store', $id), ['kind' => 'note', 'body' => 'Interna', 'send_email' => '1'], ['Accept' => 'application/json'])->assertOk();
        Mail::assertNothingQueued();

        $waiting = Stage::first('waiting')->id;
        $this->post(route('tickets.messages.store', $id), [
            'kind' => 'reply', 'body' => 'Ecco la guida', 'send_email' => '1', 'stage_id' => $waiting,
            'files' => [UploadedFile::fake()->create('guida.pdf', 20, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ticket.stage_id', $waiting);

        Mail::assertQueued(TicketReplyMail::class, function (TicketReplyMail $mail) use ($id): bool {
            $html = $mail->render();

            return $mail->hasTo('cliente@example.com')
                && str_contains($mail->envelope()->subject, Ticket::query()->find($id)->number)
                && str_contains($html, 'Ecco la guida') && ! str_contains($html, 'Interna')
                && count($mail->attachments()) === 1;
        });

        $file = $this->getJson(route('tickets.detail', $id))->json('ticket.messages');
        $url = collect($file)->firstWhere('body', 'Ecco la guida')['attachments'][0]['url'];
        $this->get($url)->assertOk()->assertDownload('guida.pdf');
        $this->get(route('tickets.attachments.download', [$this->open(), 1]))->assertNotFound();
    }

    public function test_emailing_without_an_address_is_refused(): void
    {
        $this->actingAs($this->root());

        $this->postJson(route('tickets.messages.store', $this->open()), ['kind' => 'reply', 'body' => 'Ciao', 'send_email' => true])
            ->assertJsonValidationErrors('send_email');
    }

    public function test_a_customer_message_reopens_a_resolved_ticket(): void
    {
        $this->actingAs($this->root());
        $id = $this->open();
        $this->move($id, 'done')->assertJsonPath('ticket.sla.resolution.late', false);

        $this->postJson(route('tickets.messages.store', $id), ['kind' => 'customer', 'body' => 'Non va ancora'])->assertOk();

        $ticket = Ticket::query()->find($id);
        $this->assertSame('open', $ticket->stage->category);
        $this->assertNull($ticket->resolved_at);
    }

    public function test_round_robin_and_balanced_assignment(): void
    {
        [$anna, $bruno] = [User::factory()->create(['name' => 'Anna']), User::factory()->create(['name' => 'Bruno'])];
        $team = Team::query()->sole();
        $team->members()->sync([$anna->id, $bruno->id]);
        $this->actingAs($this->root());

        $team->update(['assignment_method' => 'round_robin']);
        $this->assertSame(['Anna', 'Bruno', 'Anna'], array_map(fn (): string => $this->assignee($this->open()), range(1, 3)));

        // Anna ne ha due aperti, Bruno uno: tocca a Bruno.
        $team->update(['assignment_method' => 'balanced']);
        $this->assertSame('Bruno', $this->assignee($this->open()));
    }

    public function test_site_must_belong_to_the_customer_and_is_cleared_when_the_customer_changes(): void
    {
        $this->actingAs($this->root());
        $site = CustomerSite::factory()->create();
        $other = Customer::factory()->create();

        $this->postJson(route('tickets.store'), ['title' => 'X', 'customer_id' => $other->id, 'customer_site_id' => $site->id])
            ->assertJsonValidationErrors('customer_site_id');

        $id = $this->open(['customer_id' => $site->customer_id, 'customer_site_id' => $site->id]);
        $this->patchJson(route('tickets.update', $id), ['customer_id' => $other->id])->assertOk()->assertJsonPath('ticket.customer_site_id', null);
    }

    public function test_board_and_list_apply_the_same_filters(): void
    {
        $root = $this->root();
        $this->actingAs($root);
        $mine = $this->open(['title' => 'Router spento', 'assignee_id' => $root->id]);
        $free = $this->open(['title' => 'Fattura']);
        $closed = $this->open(['title' => 'Vecchio']);
        $this->move($closed, 'done');
        Ticket::query()->whereKey($closed)->update(['stage_changed_at' => now()->subDays(30)]);

        $ids = fn (string $route, array $query = []): array => collect($this->getJson(route($route, $query))->assertOk()->json('tickets'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$mine, $free], $ids('tickets.board'));
        $this->assertSame([$mine, $free], $ids('tickets.list'));
        $this->assertSame([$closed], $ids('tickets.list', ['status' => 'closed']));
        foreach (['tickets.board', 'tickets.list'] as $route) {
            $this->assertSame([$mine], $ids($route, ['filter' => 'mine']));
            $this->assertSame([$free], $ids($route, ['filter' => 'unassigned']));
            $this->assertSame([$mine], $ids($route, ['q' => 'router']));
            $this->assertSame([], $ids($route, ['filter' => 'late']));
        }
        $this->travelLocal('2027-02-01 10:00');
        $this->assertSame([$mine, $free], $ids('tickets.list', ['filter' => 'late']));
    }

    public function test_activities_are_planned_and_completed(): void
    {
        $this->actingAs($this->root());
        $id = $this->open();

        $activity = $this->postJson(route('tickets.activities.store', $id), ['type' => 'call', 'summary' => 'Richiamare', 'due_date' => '2027-01-13'])
            ->assertOk()->assertJsonPath('ticket.next_activity.due_date', '2027-01-13')->json('ticket.activities.0.id');
        $this->patchJson(route('tickets.activities.complete', [$id, $activity]))->assertOk()->assertJsonPath('ticket.next_activity', null);

        // L'attività di un ticket non si raggiunge passando da un altro.
        $this->patchJson(route('tickets.activities.complete', [$this->open(), $activity]))->assertNotFound();
    }

    public function test_work_orders_are_created_linked_and_unlinked(): void
    {
        $this->actingAs($this->root());
        $site = CustomerSite::factory()->create();
        $data = ['title' => 'Sostituzione router', 'scheduled_start' => '2027-01-13T09:00', 'scheduled_end' => '2027-01-13T10:00'];

        $this->postJson(route('tickets.work-orders.store', $this->open()), $data)->assertJsonValidationErrors('customer_site_id');

        $id = $this->open(['customer_id' => $site->customer_id, 'customer_site_id' => $site->id]);
        $created = $this->postJson(route('tickets.work-orders.store', $id), $data)->assertOk()->json('ticket.work_orders.0');
        $this->assertDatabaseHas('work_orders', ['id' => $created['id'], 'customer_site_id' => $site->id, 'priority' => 'medium']);
        $this->get(route('work-orders.show', $created['id']))->assertOk()->assertSee(Ticket::query()->find($id)->number);

        $this->deleteJson(route('tickets.work-orders.unlink', [$id, $created['id']]))->assertOk()->assertJsonCount(0, 'ticket.work_orders');
        $code = WorkOrder::query()->find($created['id'])->code;
        $this->postJson(route('tickets.work-orders.link', $id), ['code' => mb_strtolower($code)])->assertOk()->assertJsonCount(1, 'ticket.work_orders');
        $this->postJson(route('tickets.work-orders.link', $id), ['code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        $ticket = Ticket::factory()->create();
        $user = User::factory()->create(['role' => 'operator']);
        $user->syncRoles([]);
        $user->syncPermissions([Permission::findOrCreate('tickets.view')]);
        $this->actingAs($user);

        $this->get(route('tickets.show', $ticket))->assertOk();
        $this->postJson(route('tickets.store'), ['title' => 'X'])->assertForbidden();
        $this->patchJson(route('tickets.update', $ticket), ['priority' => 'high'])->assertForbidden();
        $this->postJson(route('tickets.messages.store', $ticket), ['kind' => 'note', 'body' => 'X'])->assertForbidden();
        $this->get(route('settings.helpdesk.index'))->assertForbidden();

        // Chi può rispondere ma non modificare non può cambiare stato rispondendo.
        $user->givePermissionTo(Permission::findOrCreate('tickets.reply'));
        $this->postJson(route('tickets.messages.store', $ticket), ['kind' => 'note', 'body' => 'X', 'stage_id' => Stage::first('done')->id])->assertForbidden();
        $this->postJson(route('tickets.messages.store', $ticket), ['kind' => 'note', 'body' => 'X'])->assertOk();
    }

    public function test_the_customer_page_lists_open_tickets(): void
    {
        $ticket = Ticket::factory()->create(['title' => 'Telefono muto']);

        $this->actingAs($this->root())->get(route('clients.show', $ticket->customer_id))->assertOk()->assertSee('Telefono muto');
    }

    public function test_tickets_appear_in_the_customer_record_only_with_the_permission(): void
    {
        $this->actingAs($this->root());
        $ticket = Ticket::factory()->create(['title' => 'Telefono muto']);
        $this->postJson(route('tickets.messages.store', $ticket), ['kind' => 'reply', 'body' => 'Verifichiamo la linea'])->assertOk();
        $record = route('clients.record.show', $ticket->customer_id);

        $this->get(route('clients.show', $ticket->customer_id))->assertOk()->assertSee('Ticket aperti</span>', false);
        $this->getJson($record)
            ->assertJsonFragment(['title' => 'Ticket aperto', 'text' => "{$ticket->fresh()->number}: Telefono muto"])
            ->assertJsonFragment(['title' => 'Risposta al cliente', 'body' => 'Verifichiamo la linea']);

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('clients.view');
        $this->actingAs($viewer)->get(route('clients.show', $ticket->customer_id))->assertOk()->assertDontSee('Ticket aperti</span>', false);
        $this->getJson($record)->assertOk()->assertJsonMissing(['title' => 'Ticket aperto']);
    }

    private function root(): User
    {
        return User::factory()->create(['role' => 'root', 'name' => 'Root']);
    }

    /** @param array<string, mixed> $data */
    private function open(array $data = []): int
    {
        return $this->postJson(route('tickets.store'), ['title' => 'Prova', ...$data])->assertOk()->json('ticket.id');
    }

    private function move(int $id, string $category): TestResponse
    {
        return $this->patchJson(route('tickets.update', $id), ['stage_id' => Stage::first($category)->id])->assertOk();
    }

    private function assignee(int $id): string
    {
        return Ticket::query()->find($id)->assignee->name;
    }

    private function travelLocal(string $moment): void
    {
        Carbon::setTestNow(Carbon::parse($moment, 'Europe/Rome'));
    }

    private function assertLocal(string $expected, string $actual): void
    {
        $this->assertSame($expected, Carbon::parse($actual)->setTimezone('Europe/Rome')->format('Y-m-d H:i'));
    }

    public function test_a_reply_is_not_marked_as_emailed_when_mail_only_goes_to_the_log(): void
    {
        $this->actingAs($this->root());
        $id = $this->open();
        config(['mail.default' => 'log']);
        Mail::fake();

        $this->postJson(route('tickets.messages.store', $id), ['kind' => 'reply', 'body' => 'Arriviamo', 'send_email' => true])
            ->assertJsonValidationErrors('send_email');
        $this->postJson(route('tickets.messages.store', $id), ['kind' => 'reply', 'body' => 'Arriviamo'])->assertOk();

        Mail::assertNothingQueued();
        $this->assertSame(0, Ticket::query()->findOrFail($id)->messages()->whereNotNull('emailed_to')->count());
    }
}
