<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Marketing\Mail\CampaignMail;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Models\MarketingDelivery;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingSubscriber;
use Tests\TestCase;

class MarketingFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_customer_import_campaign_send_tracking_and_gdpr_unsubscribe(): void
    {
        Mail::fake();
        $this->travelTo('2026-06-25 09:00');

        $admin = User::factory()->create(['role' => 'root']);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('marketing.view');

        $activeCustomer = Customer::factory()->create(['name' => 'Bottega Verde S.r.l.', 'email' => 'info@bottegaverde.example', 'status' => 'active']);
        Customer::factory()->create(['name' => 'Cliente Archiviato', 'email' => 'vecchio@archiviato.example', 'status' => 'archived']);

        // Creazione lista + import clienti attivi
        $this->actingAs($admin)->post(route('marketing.lists.store'), [
            'name' => 'Clienti Attivi 2026',
            'description' => 'Comunicazioni di servizio e novità',
        ])->assertRedirect();

        $list = MarketingList::query()->sole();
        $this->actingAs($admin)->post(route('marketing.lists.import-customers', $list), ['only_active' => 1])->assertRedirect();
        $this->assertSame(1, $list->subscribers()->count());

        // Aggiunta manuale secondo iscritto
        $this->actingAs($admin)->post(route('marketing.lists.subscribers.store', $list), [
            'email' => 'marco@studio-test.example',
            'name' => 'Marco Ferri',
            'company' => 'Studio Test',
        ])->assertRedirect();

        // Creazione campagna + invio test
        $this->actingAs($admin)->post(route('marketing.campaigns.store'), [
            'list_id' => $list->id,
            'name' => 'Aggiornamento estate 2026',
            'subject' => 'Novità estate 2026',
            'body' => 'Ciao {nome}, scopri le novità di {azienda}.',
            'cta_label' => 'Vai alle novità',
            'cta_url' => 'https://example.test/novita',
            'utm_source' => 'newsletter',
            'utm_medium' => 'email',
            'utm_campaign' => 'estate2026',
        ])->assertRedirect();

        $campaign = MarketingCampaign::query()->sole();
        $this->assertSame('MKT-2026/0001', $campaign->code);

        // Permessi: viewer non può inviare
        $this->actingAs($viewer)->post(route('marketing.campaigns.send', $campaign))->assertForbidden();

        // Invio di prova
        $this->actingAs($admin)->post(route('marketing.campaigns.test', $campaign), ['test_email' => 'prova@azienda.example'])->assertRedirect();
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail): bool => $mail->isTest && $mail->hasTo('prova@azienda.example'));

        // Invio campagna reale
        $this->actingAs($admin)->post(route('marketing.campaigns.send', $campaign))->assertRedirect(route('marketing.campaigns.show', $campaign));
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(2, MarketingDelivery::query()->where('campaign_id', $campaign->id)->count());

        // Tracking pubblico apertura GIF 1x1 + click redirect con UTM + disiscrizione GDPR
        $delivery = MarketingDelivery::query()->where('email', 'info@bottegaverde.example')->sole();
        $subscriber = MarketingSubscriber::query()->findOrFail($delivery->subscriber_id);

        auth()->logout();
        $this->get(route('marketing.public.open', $delivery->track_token))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');
        $this->assertNotNull($delivery->fresh()->opened_at);

        $this->get(route('marketing.public.click', $delivery->track_token))
            ->assertRedirect('https://example.test/novita?utm_source=newsletter&utm_medium=email&utm_campaign=estate2026');
        $this->assertNotNull($delivery->fresh()->clicked_at);

        $this->get(route('marketing.public.unsubscribe.show', ['token' => $subscriber->unsubscribe_token, 'd' => $delivery->track_token]))->assertOk();
        $this->post(route('marketing.public.unsubscribe.confirm', $subscriber->unsubscribe_token), ['d' => $delivery->track_token])->assertRedirect();

        $this->assertSame('unsubscribed', $subscriber->fresh()->status);
        $this->assertNotNull($delivery->fresh()->unsubscribed_at);

        // Verifica metriche campagna + Scheda Cliente + collegamento Documenti
        $metrics = $campaign->fresh()->metrics();
        $this->assertSame(2, $metrics['sent']);
        $this->assertSame(1, $metrics['opened']);
        $this->assertSame(1, $metrics['clicked']);
        $this->assertSame(1, $metrics['unsubscribed']);

        $this->actingAs($admin)->getJson(route('clients.record.show', $activeCustomer))
            ->assertOk()
            ->assertJsonFragment(['icon' => 'trending-up']);

        $doc = Document::factory()->create(['title' => 'Brochure Estate 2026']);
        $this->actingAs($admin)->post(route('documents.links.store', $doc), [
            'type' => 'marketing_campaign',
            'code' => 'MKT-2026/0001',
        ])->assertRedirect();
        $this->assertDatabaseHas('document_links', ['document_id' => $doc->id, 'linkable_type' => 'marketing_campaign', 'linkable_id' => $campaign->id]);
    }
}
