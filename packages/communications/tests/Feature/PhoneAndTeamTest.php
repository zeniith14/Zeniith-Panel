<?php

namespace Tests\Feature;

use App\Events\CallRecorded;
use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Communications\Models\CallRecord;
use Modules\Communications\Models\CannedResponse;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\TeamChannel;
use Tests\TestCase;

class PhoneAndTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_call_recorded_event_populates_phone_log_and_customer_record(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'Studio Tecnico Stella', 'phone' => '035 554433']);

        CallRecorded::dispatch('cdr-miss-1', '035554433', true, now(), 0, false, '104');
        CallRecorded::dispatch('cdr-miss-1', '035554433', true, now(), 0, false, '104');

        $call = CallRecord::query()->sole();
        $this->assertSame($customer->id, $call->customer_id);
        $this->assertSame('missed', $call->status);
        $this->assertTrue($call->needsCallback());

        $this->actingAs($admin)->get(route('communications.phone.index', ['pending_callback' => 1]))
            ->assertOk()
            ->assertSee('035554433')
            ->assertSee('Studio Tecnico Stella');

        // Segna come richiamato
        $this->patch(route('communications.phone.calls.update', $call), ['follow_up_done' => true])
            ->assertRedirect();
        $this->assertFalse($call->fresh()->needsCallback());

        // Appare nella scheda cliente
        $this->getJson(route('clients.record.show', $customer))
            ->assertOk()
            ->assertJsonFragment(['icon' => 'phone']);
    }

    public function test_manual_call_logging_directory_and_ticket_creation(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'Officina Boreale S.r.l.', 'phone' => '+39 02 9988776']);

        $this->actingAs($admin)->post(route('communications.phone.calls.store'), [
            'direction' => 'outbound',
            'status' => 'answered',
            'phone' => '+39 02 9988776',
            'duration_seconds' => 185,
            'notes' => 'Concordato appuntamento installazione.',
        ])->assertRedirect(route('communications.phone.index'));

        $call = CallRecord::query()->sole();
        $this->assertSame($customer->id, $call->customer_id);
        $this->assertSame('03:05', $call->formattedDuration());
        $this->assertNotNull($call->conversation_id);

        // Rubrica telefonica
        $this->get(route('communications.phone.directory', ['q' => 'Boreale']))
            ->assertOk()
            ->assertSee('Officina Boreale S.r.l.')
            ->assertSee('+39 02 9988776');

        // Apri ticket dalla chiamata
        $this->post(route('communications.phone.calls.ticket', $call))->assertRedirect();
        $this->assertNotNull($call->fresh()->ticket_id);
    }

    public function test_team_channels_respect_privacy_and_permissions(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Rossi']);
        $alice->givePermissionTo(['communications.view', 'communications.reply']);

        $bob = User::factory()->create(['name' => 'Bob Bianchi']);
        $bob->givePermissionTo(['communications.view', 'communications.reply']);

        $viewer = User::factory()->create(['name' => 'Solo Lettura']);
        $viewer->givePermissionTo(['communications.view']);

        // Alice crea un canale pubblico e uno privato solo per sé
        $this->actingAs($alice)->post(route('communications.channels.store'), [
            'name' => 'Generale',
            'description' => 'Aggiornamenti giornalieri',
        ])->assertRedirect();

        $this->actingAs($alice)->post(route('communications.channels.store'), [
            'name' => 'Direzione',
            'is_private' => true,
        ])->assertRedirect();

        $publicChannel = TeamChannel::query()->where('name', 'Generale')->sole();
        $privateChannel = TeamChannel::query()->where('name', 'Direzione')->sole();

        $this->actingAs($alice)->post(route('communications.channels.messages.store', $publicChannel), [
            'body' => 'Buongiorno a tutta la squadra!',
        ])->assertRedirect();

        // Bob vede il pubblico ma non può scrivere nel privato
        $this->actingAs($bob)->get(route('communications.channels.index', ['channel' => $publicChannel->id]))
            ->assertOk()
            ->assertSee('Buongiorno a tutta la squadra!');

        $this->actingAs($bob)->post(route('communications.channels.messages.store', $privateChannel), [
            'body' => 'Tentativo non autorizzato',
        ])->assertForbidden();

        // Solo lettura non può creare canali né scrivere
        $this->actingAs($viewer)->post(route('communications.channels.store'), ['name' => 'Altro'])->assertForbidden();
    }

    public function test_canned_responses_search_and_document_linking(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['status' => 'active', 'name' => 'Falegnameria Nord S.n.c.']);

        $this->actingAs($admin)->post(route('communications.canned-responses.store'), [
            'shortcut' => 'orari',
            'title' => 'Orari ufficio',
            'body' => 'Gentile {cliente}, siamo aperti lun-ven 9-18.',
        ])->assertRedirect();

        $canned = CannedResponse::query()->sole();
        $this->assertSame('orari', $canned->shortcut);

        $conversation = Conversation::factory()->create([
            'customer_id' => $customer->id,
            'subject' => 'Richiesta fibra ottica',
            'status' => 'open',
            'is_unread' => true,
        ]);

        // Ricerca nella casella
        $this->getJson(route('communications.list', ['q' => 'fibra', 'unread' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'conversations');

        // Collegamento documento del core alla conversazione
        $doc = Document::factory()->create(['customer_id' => $customer->id, 'title' => 'Planimetria sede']);
        $this->post(route('documents.links.store', $doc), [
            'type' => 'conversation',
            'code' => "CONV-{$conversation->id}",
        ])->assertRedirect();

        $this->assertDatabaseHas('document_links', [
            'document_id' => $doc->id,
            'linkable_type' => 'conversation',
            'linkable_id' => $conversation->id,
        ]);

        $this->delete(route('communications.canned-responses.destroy', $canned))->assertRedirect();
        $this->assertModelMissing($canned);
    }
}
