<?php

namespace Modules\Helpdesk\Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Helpdesk\Mail\PortalLinkMail;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\Portal;
use Modules\Helpdesk\Support\TicketService;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private function ticket(): Ticket
    {
        $ticket = app(TicketService::class)->open(['title' => 'Stampante ferma', 'contact_email' => 'Cliente@example.test', 'description' => 'testo riservato']);
        app(TicketService::class)->addMessage($ticket, User::factory()->create(), 'note', 'nota riservata');
        app(TicketService::class)->addMessage($ticket, User::factory()->create(), 'reply', 'risposta visibile');

        return $ticket->fresh();
    }

    private function enablePortal(): void
    {
        Team::query()->update(['portal_enabled' => true]);
    }

    public function test_the_portal_is_closed_until_a_team_enables_it(): void
    {
        $ticket = $this->ticket();

        $this->get(route('portal.access'))->assertNotFound();
        $this->get(Portal::ticketUrl($ticket))->assertNotFound();
    }

    public function test_the_emailed_link_ignores_a_forged_host(): void
    {
        config(['app.url' => 'https://pannello.example.test']);
        Mail::fake();
        $this->ticket();
        $this->enablePortal();

        $this->post('http://falso.example.test'.route('portal.link', absolute: false), ['email' => 'cliente@example.test']);

        Mail::assertQueued(PortalLinkMail::class, fn (PortalLinkMail $mail): bool => str_starts_with($mail->url, 'https://pannello.example.test/'));
    }

    public function test_the_customer_reads_replies_and_answers_through_a_signed_link(): void
    {
        Mail::fake();
        $ticket = $this->ticket();
        $this->enablePortal();

        $this->get(route('portal.ticket', $ticket))->assertForbidden();
        $this->get(Portal::ticketUrl($ticket))->assertOk()
            ->assertSee('risposta visibile')->assertDontSee('nota riservata')->assertDontSee('testo riservato');

        $this->post(route('portal.link'), ['email' => 'sconosciuto@example.test'])->assertSessionHas('status');
        Mail::assertNothingQueued();
        $this->post(route('portal.link'), ['email' => 'cliente@example.test'])->assertSessionHas('status');
        Mail::assertQueued(PortalLinkMail::class, 1);

        $this->get(Portal::signed('portal.list', ['email' => 'cliente@example.test']))->assertOk()->assertSee($ticket->number);
        $this->post(Portal::signed('portal.reply', ['ticket' => $ticket->id]), ['body' => 'ancora ferma'])->assertSessionHasNoErrors();
        $this->assertSame('customer', $ticket->messages()->where('body', 'ancora ferma')->value('kind'));

        $this->post(Portal::signed('portal.store', ['email' => 'cliente@example.test']), ['title' => 'Altro guasto', 'body' => 'Non va'])->assertSessionHasNoErrors();
        $this->assertSame('portal', Ticket::query()->where('title', 'Altro guasto')->sole()->channel);
    }

    public function test_a_resolved_ticket_asks_for_a_rating_once(): void
    {
        Mail::fake();
        $ticket = $this->ticket();
        $this->enablePortal();
        $rate = Portal::signed('portal.rate', ['ticket' => $ticket->id]);

        $this->post($rate, ['rating' => 3])->assertNotFound();

        app(TicketService::class)->update($ticket->fresh(), ['stage_id' => Stage::first('done')->id]);
        Mail::assertQueued(PortalLinkMail::class, 1);

        $this->post($rate, ['rating' => 9])->assertSessionHasErrors('rating');
        $this->post($rate, ['rating' => 3, 'comment' => 'veloci'])->assertSessionHasNoErrors();
        $this->assertSame(3, $ticket->fresh()->rating);
        $this->actingAs(User::factory()->create(['role' => 'root']))->get(route('settings.helpdesk.index'))->assertOk()->assertSee('Contento: 1');
    }

    public function test_a_customer_without_tickets_can_open_the_first_one(): void
    {
        Mail::fake();
        $this->enablePortal();
        $customer = Customer::factory()->create(['email' => 'nuovo@example.test', 'status' => 'active']);

        $this->post(route('portal.link'), ['email' => 'Nuovo@example.test'])->assertSessionHas('status');
        Mail::assertQueued(PortalLinkMail::class, 1);
        $this->post(Portal::signed('portal.store', ['email' => 'nuovo@example.test']), ['title' => 'Linea lenta', 'body' => 'Da stamattina'])->assertSessionHasNoErrors();
        $this->assertSame($customer->id, Ticket::query()->sole()->customer_id);

        $this->post(Portal::signed('portal.store', ['email' => 'estraneo@example.test']), ['title' => 'x', 'body' => 'y'])->assertNotFound();
    }

    public function test_a_ticket_waiting_too_long_closes_itself_only_if_the_team_asks(): void
    {
        Mail::fake();
        $ticket = $this->ticket();
        app(TicketService::class)->update($ticket, ['stage_id' => Stage::first('waiting')->id]);
        $this->travel(8)->days();

        $this->artisan('helpdesk:close-stale')->assertSuccessful();
        $this->assertSame('waiting', $ticket->fresh()->stage->category);
        Team::query()->update(['auto_close_days' => 7]);
        $this->artisan('helpdesk:close-stale')->assertSuccessful();
        $this->assertSame('done', $ticket->fresh()->stage->category);
    }
}
