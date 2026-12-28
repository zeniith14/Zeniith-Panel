<?php

namespace Modules\Helpdesk\Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use DirectoryTree\ImapEngine\FileMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Helpdesk\Models\Mailbox;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\MailboxReader;
use Modules\Helpdesk\Support\MailIntake;
use Modules\Helpdesk\Support\TicketService;
use RuntimeException;
use Tests\TestCase;

class MailIntakeTest extends TestCase
{
    use RefreshDatabase;

    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->mailbox = Mailbox::query()->create([
            'team_id' => Team::query()->sole()->id, 'address' => 'assistenza@example.com', 'host' => 'imap.example.com', 'port' => 993,
            'encryption' => 'ssl', 'username' => 'assistenza', 'password' => 'segreta', 'uid_validity' => 1, 'last_uid' => 0,
        ]);
    }

    public function test_an_email_opens_a_ticket_for_the_matching_customer(): void
    {
        $customer = Customer::factory()->create(['email' => 'altro@example.com, Mario@example.com']);

        $ticket = $this->receive(['Subject' => '=?UTF-8?Q?Linea_gi=C3=B9?='], 'Non naviga nulla.');

        $this->assertSame('Linea giù', $ticket->title);
        $this->assertSame('email', $ticket->channel);
        $this->assertSame($customer->id, $ticket->customer_id);
        $this->assertSame(['Mario Rossi', 'mario@example.com'], [$ticket->contact_name, $ticket->contact_email]);
        $this->assertNotNull($ticket->resolution_due_at);
        $this->assertSame('Non naviga nulla.', $this->lastMessage($ticket)->body);
    }

    public function test_the_same_email_is_imported_once(): void
    {
        $this->receive();
        $this->assertNull($this->receive());
        $this->assertSame(1, Ticket::query()->count());
    }

    public function test_an_address_shared_by_two_customers_is_left_to_the_operator(): void
    {
        Customer::factory()->count(2)->create(['email' => 'mario@example.com']);

        $this->assertNull($this->receive()->customer_id);
    }

    public function test_a_reply_to_our_email_reopens_the_ticket_without_the_quoted_text(): void
    {
        $ticket = Ticket::factory()->create();
        $service = app(TicketService::class);
        $sent = $service->addMessage($ticket, User::factory()->create(), 'reply', 'Risolto?', emailTo: 'mario@example.com', stageId: Stage::first('done')->id);

        $reply = $this->receive(
            ['Subject' => 'Re: altro oggetto', 'References' => "<uno@example.com>\r\n <{$sent->email_message_id}>"],
            "No, ancora fermo.\n\nIl giorno lun 11 gen 2027 alle 10:00 Assistenza <assistenza@example.com>\nha scritto:\n\n> Risolto?\n> Ciao",
        );

        $this->assertTrue($reply->is($ticket));
        $this->assertSame('No, ancora fermo.', $this->lastMessage($ticket)->body);
        $this->assertSame('open', $ticket->fresh()->stage->category);
    }

    public function test_answers_written_below_the_quote_are_kept(): void
    {
        $ticket = $this->receive([], "Il giorno 11 gen Assistenza ha scritto:\n> Quale modello?\nIl modello è X1.");

        $this->assertStringContainsString('Il modello è X1.', $this->lastMessage($ticket)->body);
    }

    public function test_the_number_in_the_subject_counts_only_from_a_known_address(): void
    {
        $ticket = Ticket::factory()->create(['contact_email' => 'mario@example.com']);
        $subject = "Re: [{$ticket->number}] Prova";

        $this->assertTrue($this->receive(['Subject' => $subject])->is($ticket));
        $this->assertFalse($this->receive(['Subject' => $subject, 'From' => 'Estraneo <x@example.net>', 'Message-ID' => '<due@example.net>'])->is($ticket));
    }

    public function test_the_number_in_the_subject_is_recognised_in_any_format(): void
    {
        foreach (['TK-2026-000501', 'ASS/26.0007'] as $index => $number) {
            $ticket = Ticket::factory()->create(['contact_email' => 'mario@example.com', 'number' => $number]);

            $this->assertTrue($this->receive(['Subject' => "Re: [{$number}] Guasto 2026", 'Message-ID' => "<n{$index}@example.com>"])->is($ticket));
        }
    }

    public function test_automatic_replies_become_notes_and_never_open_tickets(): void
    {
        $this->assertNull($this->receive(['Auto-Submitted' => 'auto-replied']));
        $this->assertNull($this->receive(['From' => 'MAILER-DAEMON@example.com']));

        $ticket = Ticket::factory()->stage('waiting')->create(['contact_email' => 'mario@example.com']);
        $this->receive(['Auto-Submitted' => 'auto-replied', 'Subject' => "Fuori ufficio [{$ticket->number}]"]);

        $this->assertSame('note', $this->lastMessage($ticket)->kind);
        $this->assertSame('waiting', $ticket->fresh()->stage->category);
    }

    public function test_html_only_emails_and_attachments(): void
    {
        $ticket = $this->receive(['Content-Type' => 'multipart/mixed; boundary="b"'], implode("\r\n", [
            '--b', 'Content-Type: text/html; charset=utf-8', '', '<style>p{}</style><p>Ciao &egrave;<br>rotto</p><script>x()</script>',
            '--b', 'Content-Type: text/plain; name="log.txt"', 'Content-Disposition: attachment; filename="../log.txt"', '', 'riga di log',
            '--b', 'Content-Type: application/octet-stream', 'Content-Disposition: attachment; filename="virus.exe"', 'Content-Transfer-Encoding: base64', '', base64_encode("MZ\x90\x00".str_repeat("\x00\x01", 50)),
            '--b--', '',
        ]));

        $message = $this->lastMessage($ticket);
        $this->assertStringStartsWith("Ciao è\nrotto", $message->body);
        $this->assertStringNotContainsString('x()', $message->body);
        $this->assertStringContainsString('virus.exe', $message->body);
        $this->assertSame(['log.txt'], $message->attachments->pluck('original_name')->all());
        Storage::disk('local')->assertExists($message->attachments->sole()->path);
    }

    public function test_the_mailbox_is_saved_only_if_the_login_works_and_the_password_stays_hidden(): void
    {
        $this->mailbox->delete();
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $team = Team::query()->sole();
        $data = ['address' => 'assistenza@example.com', 'host' => 'imap.example.com', 'port' => 993, 'encryption' => 'ssl', 'username' => 'u', 'password' => 'segretissima', 'is_active' => '1'];

        $this->mock(MailboxReader::class)->shouldReceive('start')->once()->andThrow(new RuntimeException('Login failed'));
        $this->put(route('settings.helpdesk.mailbox.update', $team), $data)->assertSessionHasErrors('mailbox')->assertSessionMissing('_old_input.password');
        $this->assertSame(0, Mailbox::query()->count());

        $this->mock(MailboxReader::class)->shouldReceive('start')->once()->andReturnUsing(fn (Mailbox $mailbox) => $mailbox->fill(['uid_validity' => 1, 'last_uid' => 9]));
        $this->put(route('settings.helpdesk.mailbox.update', $team), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('helpdesk_mailboxes', ['password' => 'segretissima']);
        $this->assertSame('segretissima', Mailbox::query()->sole()->password);
        $this->get(route('settings.helpdesk.index'))->assertOk()->assertSee('assistenza@example.com')->assertDontSee('segretissima');

        // Verso un altro server la password salvata non parte.
        $this->put(route('settings.helpdesk.mailbox.update', $team), [...$data, 'host' => 'altro.example.net', 'password' => ''])->assertSessionHasErrors('mailbox');
    }

    /** @param array<string, string> $headers */
    private function receive(array $headers = [], string $body = 'Aiuto'): ?Ticket
    {
        $headers = ['From' => 'Mario Rossi <Mario@example.com>', 'To' => 'assistenza@example.com', 'Subject' => 'Aiuto', 'Message-ID' => '<uno@example.org>', 'Content-Type' => 'text/plain; charset=utf-8', ...$headers];
        $raw = implode("\r\n", array_map(fn (string $name, string $value): string => "{$name}: {$value}", array_keys($headers), $headers))."\r\n\r\n".$body;

        return app(MailIntake::class)->receive($this->mailbox, new FileMessage($raw));
    }

    private function lastMessage(Ticket $ticket): Message
    {
        return $ticket->messages()->where('kind', '!=', 'event')->latest('id')->firstOrFail();
    }
}
