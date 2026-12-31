<?php

namespace Modules\Ai\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Ai\Models\AiRequest;
use Modules\Ai\Models\AiSetting;
use Modules\Ai\Support\Destination;
use Modules\Ai\Support\Redactor;
use Modules\Helpdesk\Models\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'root']);
        $this->actingAs($this->admin);
        Http::preventStrayRequests();
    }

    public function test_the_page_opens_with_the_assistant_off(): void
    {
        $this->get(route('settings.ai.index'))->assertOk()->assertSee('Spento');
    }

    public function test_an_external_service_needs_consent_and_a_key_that_stays_encrypted(): void
    {
        $data = ['provider' => 'openai', 'model' => 'modello-di-prova', 'api_key' => 'chiave-finta-123', 'timeout' => 60];

        $this->put(route('settings.ai.update'), $data)->assertSessionHasErrors('external_consent');
        $this->put(route('settings.ai.update'), [...$data, 'external_consent' => '1'])->assertSessionHasNoErrors();

        $setting = AiSetting::current();
        $this->assertTrue($setting->isUsable());
        $this->assertSame('chiave-finta-123', $setting->api_key);
        $this->assertStringNotContainsString('chiave-finta-123', DB::table('ai_settings')->value('api_key'));
        $this->assertSame($this->admin->id, $setting->consented_by_id);
        $this->get(route('settings.ai.index'))->assertOk()->assertDontSee('chiave-finta-123');
    }

    public function test_a_saved_key_is_never_sent_to_another_address(): void
    {
        $this->configure(['provider' => 'openai-compatible', 'url' => 'http://modello.lan/v1', 'api_key' => 'chiave-finta-123']);

        $this->put(route('settings.ai.update'), ['provider' => 'openai-compatible', 'url' => 'http://altro.lan/v1', 'model' => 'modello', 'timeout' => 60])
            ->assertSessionHasNoErrors();

        $this->assertNull(AiSetting::current()->api_key);
    }

    public function test_a_local_model_needs_neither_key_nor_consent(): void
    {
        $this->put(route('settings.ai.update'), ['provider' => 'ollama', 'url' => 'http://ollama:11434', 'model' => 'qwen3:4b', 'timeout' => 120])
            ->assertSessionHasNoErrors();

        $this->assertTrue(AiSetting::current()->isUsable());
    }

    public function test_the_models_are_asked_to_the_service_and_the_connection_can_be_tried(): void
    {
        $this->configure();
        Http::fake([
            'ollama:11434/api/tags' => Http::response(['models' => [['name' => 'qwen3:4b'], ['name' => 'gemma3:4b']]]),
            'ollama:11434/api/chat' => Http::response($this->ollamaAnswer('pronto')),
        ]);

        $this->post(route('settings.ai.models'))->assertSessionHas('ai_models', ['gemma3:4b', 'qwen3:4b']);
        $this->post(route('settings.ai.test'))->assertSessionHas('status', 'Il modello risponde.');
    }

    public function test_a_refused_key_is_reported_without_the_answer_of_the_service(): void
    {
        $this->configureExternal();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'dettaglio riservato']], 401)]);

        $this->post(route('settings.ai.test'))->assertSessionHasErrors(['provider' => 'Il servizio ha rifiutato la chiave.']);
    }

    public function test_a_summary_uses_the_saved_local_model_and_the_log_keeps_no_text(): void
    {
        $this->configure();
        $ticket = $this->ticket();
        Http::fake(['ollama:11434/api/chat' => Http::response($this->ollamaAnswer('<think>ragiono</think>Il collegamento cade.'))]);

        $answer = $this->postJson(route('tickets.ai.store', [$ticket, 'summary']))->assertAccepted()->json('answer');

        $this->getJson(route('tickets.ai.show', [$ticket, $answer]))->assertExactJson(['status' => 'done', 'text' => 'Il collegamento cade.']);
        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'nota riservata') && str_contains($request->body(), 'qwen3:4b'));

        $log = AiRequest::query()->sole();
        $this->assertSame([$this->admin->id, 'ticket_summary', false, true], [$log->user_id, $log->feature, $log->external, $log->succeeded]);
        $this->assertStringNotContainsString('nota riservata', json_encode(DB::table('ai_requests')->first()));
        $this->assertSame(2, $ticket->messages()->count());
    }

    public function test_a_draft_for_an_external_service_leaves_out_notes_and_contacts(): void
    {
        $this->configureExternal();
        $ticket = $this->ticket();
        Http::fake(['api.openai.com/v1/responses' => Http::response($this->openAiAnswer('Buongiorno, controlliamo.'))]);

        $answer = $this->postJson(route('tickets.ai.store', [$ticket, 'reply']))->assertAccepted()->json('answer');

        $this->getJson(route('tickets.ai.show', [$ticket, $answer]))->assertJson(['status' => 'done', 'text' => 'Buongiorno, controlliamo.']);
        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return $request->hasHeader('Authorization', 'Bearer chiave-finta-123')
                && $request['store'] === false
                && ! str_contains($body, 'nota riservata')
                && ! str_contains($body, 'mario@example.com')
                && ! str_contains($body, '333 1234567')
                && ! str_contains($body, 'referente@example.com');
        });
    }

    public function test_a_failure_is_told_to_the_user_and_logged(): void
    {
        $this->configure();
        $ticket = $this->ticket();
        Http::fake(['ollama:11434/*' => Http::response([], 404)]);

        $answer = $this->postJson(route('tickets.ai.store', [$ticket, 'summary']))->assertAccepted()->json('answer');

        $this->getJson(route('tickets.ai.show', [$ticket, $answer]))->assertJson(['status' => 'failed', 'message' => 'Modello o indirizzo non trovato.']);
        $this->assertFalse(AiRequest::query()->sole()->succeeded);
    }

    public function test_the_answer_belongs_to_who_asked_for_it(): void
    {
        $this->configure();
        $ticket = $this->ticket();
        Http::fake(['ollama:11434/api/chat' => Http::response($this->ollamaAnswer('testo'))]);
        $answer = $this->postJson(route('tickets.ai.store', [$ticket, 'summary']))->json('answer');

        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->getJson(route('tickets.ai.show', [$ticket, $answer]))->assertNotFound();
    }

    public function test_without_configuration_the_ticket_has_no_assistant(): void
    {
        $ticket = $this->ticket();

        $this->postJson(route('tickets.ai.store', [$ticket, 'summary']))->assertNotFound();
        $this->get(route('tickets.show', $ticket))->assertViewHas('config', fn (array $config): bool => $config['can']['ai'] === false);
    }

    public function test_asking_needs_the_permission(): void
    {
        $this->configure();
        $ticket = $this->ticket();
        $operator = User::factory()->create();
        $operator->givePermissionTo('tickets.view', 'tickets.reply');

        $this->actingAs($operator)->postJson(route('tickets.ai.store', [$ticket, 'summary']))->assertForbidden();
        $this->get(route('settings.ai.index'))->assertForbidden();
    }

    public function test_on_the_public_demo_the_assistant_stays_off(): void
    {
        $this->configure();
        config(['demo.enabled' => true]);

        $this->get(route('tickets.show', $this->ticket()))->assertViewHas('config', fn (array $config): bool => $config['can']['ai'] === false);
    }

    /** @return array<string, array{string, ?string, string, bool}> */
    public static function destinations(): array
    {
        return [
            'container' => ['ollama', 'http://ollama:11434', 'qwen3:4b', false],
            'rete di casa' => ['ollama', 'http://192.168.1.20:11434', 'qwen3:4b', false],
            'stesso computer' => ['openai-compatible', 'http://127.0.0.1:1234/v1', 'modello', false],
            'modello ospitato da terzi' => ['ollama', 'http://ollama:11434', 'qwen3:480b-cloud', true],
            'indirizzo pubblico' => ['ollama', 'http://8.8.8.8:11434', 'qwen3:4b', true],
            'dominio' => ['openai-compatible', 'https://ai.example.com/v1', 'modello', true],
            'servizio noto' => ['anthropic', null, 'modello', true],
        ];
    }

    #[DataProvider('destinations')]
    public function test_it_knows_when_texts_leave_the_network(string $provider, ?string $url, string $model, bool $external): void
    {
        $this->assertSame($external, (new Destination($provider, $url, $model))->isExternal());
    }

    public function test_contacts_are_hidden_but_addresses_and_dates_stay(): void
    {
        $redactor = new Redactor;

        $this->assertSame(
            'Scrivi a [email] o chiama [telefono]. IBAN [IBAN], CF [codice fiscale].',
            $redactor->redact('Scrivi a anna.rossi@example.org o chiama +39 333 1234567. IBAN IT60X0542811101000000123456, CF RSSNNA80A41H501U.'),
        );
        $text = 'Dal 2026-12-31 il router 192.168.100.200 si riavvia: ticket TK-00012345.';
        $this->assertSame($text, $redactor->redact($text));
    }

    /** @param array<string, mixed> $attributes */
    private function configure(array $attributes = []): AiSetting
    {
        return AiSetting::query()->create(['provider' => 'ollama', 'url' => 'http://ollama:11434', 'model' => 'qwen3:4b', ...$attributes]);
    }

    private function configureExternal(): void
    {
        $this->configure(['provider' => 'openai', 'url' => null, 'model' => 'modello-di-prova', 'api_key' => 'chiave-finta-123',
            'consented_destination' => 'openai|https://api.openai.com/v1']);
    }

    private function ticket(): Ticket
    {
        $ticket = Ticket::factory()->create([
            'title' => 'La linea cade', 'description' => 'Chiamatemi al 333 1234567 o a mario@example.com',
            'contact_email' => 'referente@example.com',
        ]);
        $ticket->messages()->create(['kind' => 'reply', 'body' => 'Stiamo controllando.']);
        $ticket->messages()->create(['kind' => 'note', 'body' => 'nota riservata']);

        return $ticket;
    }

    /** @return array<string, mixed> */
    private function ollamaAnswer(string $text): array
    {
        return ['model' => 'qwen3:4b', 'message' => ['role' => 'assistant', 'content' => $text], 'done' => true, 'done_reason' => 'stop'];
    }

    /** @return array<string, mixed> */
    private function openAiAnswer(string $text): array
    {
        return ['id' => 'risposta', 'model' => 'modello-di-prova', 'status' => 'completed', 'output' => [[
            'type' => 'message', 'status' => 'completed', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]],
        ]]];
    }
}
