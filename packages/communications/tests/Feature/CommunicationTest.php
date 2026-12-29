<?php

namespace Tests\Feature;

use App\Events\CallRecorded;
use App\Models\Customer;
use App\Models\User;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Communications\Jobs\DeliverMessage;
use Modules\Communications\Jobs\ReceiveWebhookMessage;
use Modules\Communications\Mail\ReplyMail;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;
use Modules\Communications\Models\Mailbox;
use Modules\Communications\Models\Webhook;
use Modules\Communications\Support\Inbox;
use Modules\Helpdesk\Models\Team;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'root']));
        $this->customer = Customer::factory()->create(['status' => 'active', 'email' => 'cliente@example.test', 'phone' => '081 1234567']);
    }

    public function test_a_signed_webhook_message_arrives_once_and_finds_the_customer_by_phone(): void
    {
        $webhook = $this->webhook();
        $payload = ['external_id' => 'wa-1', 'from' => '+39 081 1234567', 'text' => 'Non va internet'];
        auth()->logout();

        $this->deliver($webhook, $payload)->assertStatus(202);
        $this->deliver($webhook, $payload)->assertStatus(202);
        Queue::pushed(ReceiveWebhookMessage::class)->each(fn (ReceiveWebhookMessage $job) => app()->call($job->handle(...)));

        $conversation = Conversation::query()->sole();
        $this->assertSame(['whatsapp', $this->customer->id, true], [$conversation->channel, $conversation->customer_id, $conversation->is_unread]);
        $this->assertSame(1, $conversation->messages()->count());
    }

    public function test_a_wrong_or_old_signature_is_refused(): void
    {
        $webhook = $this->webhook();
        $payload = ['external_id' => '1', 'from' => 'x', 'text' => 'y'];

        $this->deliver($webhook, $payload, secret: 'altro')->assertUnauthorized();
        $this->deliver($webhook, $payload, age: 600)->assertUnauthorized();

        Queue::assertNotPushed(ReceiveWebhookMessage::class);
    }

    public function test_an_email_reply_goes_out_and_the_answer_returns_to_the_same_conversation(): void
    {
        Mail::fake();
        $mailbox = Mailbox::query()->create(['address' => 'info@example.test', 'host' => 'imap', 'username' => 'u', 'password' => 'p']);
        $reader = app(\Modules\Communications\Support\MailboxReader::class);
        $email = fn (string $id, string $extra = '') => new FakeMessage(1, [], "Message-ID: <{$id}>\r\nFrom: Mario <cliente@example.test>\r\nSubject: Guasto\r\n{$extra}\r\nAiuto");

        $reader->receive($mailbox, $email('a@cliente'));
        $reader->receive($mailbox, $email('a@cliente'));
        $conversation = Conversation::query()->sole();
        $this->assertSame($this->customer->id, $conversation->customer_id);

        $this->postJson(route('communications.messages.store', $conversation), ['body' => 'Arriviamo', 'note' => false])->assertOk();
        $reply = ConversationMessage::query()->where('direction', 'outbound')->sole();
        app()->call((new DeliverMessage($reply->id))->handle(...));
        Mail::assertSent(ReplyMail::class, fn (ReplyMail $mail): bool => $mail->hasTo('cliente@example.test'));
        $this->assertSame('sent', $reply->refresh()->delivery_status);

        $reader->receive($mailbox, $email('b@cliente', 'In-Reply-To: <'.$reply->getExternalId('comm-email').">\r\n"));
        $this->assertSame(1, Conversation::query()->count());
        $this->assertSame(3, $conversation->messages()->count());
    }

    public function test_a_webhook_reply_is_signed_and_a_note_never_leaves(): void
    {
        Http::fake();
        $webhook = $this->webhook('https://bot.example.test/in');
        $conversation = Conversation::factory()->create(['channel' => 'whatsapp', 'webhook_id' => $webhook->id, 'contact_address' => '333']);

        $this->postJson(route('communications.messages.store', $conversation), ['body' => 'interna', 'note' => true])->assertOk();
        Queue::assertNotPushed(DeliverMessage::class);
        $this->postJson(route('communications.messages.store', $conversation), ['body' => 'Ciao', 'note' => false])->assertOk();
        Queue::pushed(DeliverMessage::class)->each(fn (DeliverMessage $job) => app()->call($job->handle(...)));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request->header('X-Signature')[0] === $webhook->sign($request->header('X-Timestamp')[0], $request->body()));
    }

    public function test_calls_are_logged_once_and_show_on_the_customer(): void
    {
        $call = fn () => CallRecorded::dispatch('cdr-1', '0811234567', true, now(), 65);
        $call();
        $call();

        $this->assertSame(1, ConversationMessage::query()->count());
        $this->get(route('clients.show', $this->customer))->assertOk()->assertSee('Comunicazioni');
        $this->getJson(route('communications.list', ['channel' => 'call_log']))->assertOk()->assertJsonPath('conversations.0.customer', $this->customer->name);
    }

    public function test_a_note_can_be_written_and_turned_into_a_ticket(): void
    {
        $id = $this->postJson(route('communications.store'), ['subject' => 'Incontro', 'body' => 'Vuole un preventivo', 'customer_code' => $this->customer->code])
            ->assertOk()->json('conversation.id');

        $this->postJson(route('communications.ticket', $id))->assertOk()->assertJsonPath('conversation.can_open_ticket', false);

        $this->assertNotNull(Conversation::query()->sole()->ticket_id);
        $this->get(route('communications.index'))->assertOk()->assertSee('communications-inbox');
    }

    public function test_the_pages_need_their_permissions(): void
    {
        $conversation = Conversation::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('communications.index'))->assertForbidden();
        $this->getJson(route('communications.show', $conversation))->assertForbidden();
        $this->get(route('communications.settings'))->assertForbidden();
    }

    public function test_a_mailbox_is_read_by_one_side_only(): void
    {
        Mailbox::query()->create(['address' => 'info@example.test', 'host' => 'imap', 'username' => 'u', 'password' => 'p']);
        $team = Team::query()->create(['name' => 'Supporto', 'working_days' => [1, 2, 3, 4, 5]]);

        $this->put(route('settings.helpdesk.mailbox.update', $team), [
            'address' => 'INFO@example.test', 'host' => 'imap.example.test', 'port' => 993, 'encryption' => 'ssl', 'username' => 'u', 'password' => 'p',
        ])->assertSessionHasErrors('mailbox');

        $this->assertNull($team->mailbox()->first());
    }

    private function webhook(?string $outbound = null): Webhook
    {
        return Webhook::query()->create(['name' => 'Bot', 'channel' => 'whatsapp', 'slug' => 'prova'.fake()->unique()->numerify('###'), 'secret' => 'segreto', 'outbound_url' => $outbound]);
    }

    /** @param array<string, mixed> $payload */
    private function deliver(Webhook $webhook, array $payload, string $secret = 'segreto', int $age = 0)
    {
        $body = json_encode($payload);
        $timestamp = (string) (now()->timestamp - $age);

        return $this->call('POST', route('communications.webhook', $webhook->slug), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', "{$timestamp}.{$body}", $secret),
        ], $body);
    }
}
