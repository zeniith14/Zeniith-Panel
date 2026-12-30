<?php

namespace Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Modules\Marketing\Mail\CampaignMail;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Models\MarketingList;
use Modules\Marketing\Models\MarketingTemplate;
use Modules\Marketing\Support\CampaignSender;

class MarketingCampaignController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        $campaigns = MarketingCampaign::query()
            ->with(['list:id,name', 'creator:id,name'])
            ->withCount([
                'deliveries as sent_count' => fn ($q) => $q->where('status', 'sent'),
                'deliveries as opened_count' => fn ($q) => $q->whereNotNull('opened_at'),
                'deliveries as clicked_count' => fn ($q) => $q->whereNotNull('clicked_at'),
            ])
            ->when($status !== '' && array_key_exists($status, MarketingCampaign::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('marketing::campaigns.index', [
            'campaigns' => $campaigns,
            'lists' => MarketingList::query()->where('is_active', true)->orderBy('name')->get(),
            'templates' => MarketingTemplate::query()->orderBy('name')->get(),
            'currentStatus' => $status,
            'statuses' => MarketingCampaign::STATUSES,
        ]);
    }

    public function store(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $this->validateCampaign($request);
        $data['code'] = $sequences->next('marketing_campaign');
        $data['status'] = filled($data['scheduled_at'] ?? null) ? 'scheduled' : 'draft';
        $data['created_by'] = $request->user()->id;

        $campaign = MarketingCampaign::query()->create($data);

        return redirect()->route('marketing.campaigns.show', $campaign)->with('status', "Campagna {$campaign->code} creata.");
    }

    public function show(MarketingCampaign $campaign, CampaignSender $sender): View
    {
        $campaign->load(['list', 'creator:id,name', 'deliveries' => fn ($q) => $q->limit(100)]);

        $linkedDocuments = Document::query()
            ->whereIn('id', DocumentLink::query()->where('linkable_type', 'marketing_campaign')->where('linkable_id', $campaign->id)->select('document_id'))
            ->get(['id', 'title', 'number']);

        return view('marketing::campaigns.show', [
            'campaign' => $campaign,
            'metrics' => $campaign->metrics(),
            'eligibleCount' => $sender->recipients($campaign)->count(),
            'lists' => MarketingList::query()->where('is_active', true)->orderBy('name')->get(),
            'linkedDocuments' => $linkedDocuments,
        ]);
    }

    public function update(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        abort_unless(in_array($campaign->status, ['draft', 'scheduled'], true), 403, 'Non puoi modificare una campagna già inviata.');
        abort_if($campaign->status === 'scheduled' && $request->user()->cannot('marketing.send'), 403, 'La campagna è programmata: la modifica solo chi può inviare.');

        $data = $this->validateCampaign($request);
        $data['status'] = filled($data['scheduled_at'] ?? null) ? 'scheduled' : 'draft';

        $campaign->update($data);

        return redirect()->route('marketing.campaigns.show', $campaign)->with('status', 'Campagna aggiornata.');
    }

    public function sendTest(Request $request, MarketingCampaign $campaign): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        Mail::to($data['test_email'])->send(new CampaignMail(
            campaign: $campaign,
            renderedBody: $campaign->renderBodyFor($request->user()->name, 'Azienda di prova', $data['test_email']),
            ctaUrl: $campaign->resolvedCtaUrl(),
            openPixelUrl: null,
            unsubscribeUrl: null,
            isTest: true,
        ));

        return back()->with('status', "Email di prova inviata a {$data['test_email']}.");
    }

    public function send(MarketingCampaign $campaign, CampaignSender $sender): RedirectResponse
    {
        abort_unless(in_array($campaign->status, ['draft', 'scheduled'], true), 403, 'Questa campagna è già stata inviata o annullata.');

        if (! $sender->recipients($campaign)->exists()) {
            return back()->withErrors(['send' => 'La lista selezionata non ha nessun iscritto attivo.']);
        }

        $result = $sender->send($campaign);
        abort_if($result === null, 403, 'Questa campagna è già in invio.');

        return redirect()->route('marketing.campaigns.show', $campaign)
            ->with('status', "Campagna inviata: {$result['sent']} email spedite".($result['failed'] > 0 ? ", {$result['failed']} errori." : '.'));
    }

    /** Toglie la programmazione: la campagna torna in bozza. */
    public function unschedule(MarketingCampaign $campaign): RedirectResponse
    {
        abort_unless($campaign->status === 'scheduled', 403, 'La campagna non è programmata.');

        $campaign->update(['status' => 'draft', 'scheduled_at' => null]);

        return back()->with('status', 'Programmazione annullata.');
    }

    public function destroy(MarketingCampaign $campaign): RedirectResponse
    {
        $campaign->delete();

        return redirect()->route('marketing.campaigns.index')->with('status', 'Campagna eliminata.');
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:50000'],
        ]);

        MarketingTemplate::query()->create([...$data, 'created_by' => $request->user()->id]);

        return back()->with('status', 'Modello email salvato.');
    }

    public function destroyTemplate(MarketingTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('status', 'Modello eliminato.');
    }

    /** @return array<string, mixed> */
    private function validateCampaign(Request $request): array
    {
        return $request->validate([
            'list_id' => ['required', 'exists:marketing_lists,id'],
            'name' => ['required', 'string', 'max:180'],
            'subject' => ['required', 'string', 'max:200'],
            'from_name' => ['nullable', 'string', 'max:120'],
            'from_email' => ['nullable', 'email', 'max:190'],
            'body' => ['required', 'string', 'max:50000'],
            'cta_label' => ['nullable', 'string', 'max:120'],
            'cta_url' => ['nullable', 'url:http,https', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:80'],
            'utm_medium' => ['nullable', 'string', 'max:80'],
            'utm_campaign' => ['nullable', 'string', 'max:80'],
            // Programmare è inviare: serve lo stesso permesso.
            'scheduled_at' => $request->user()->can('marketing.send') ? ['nullable', 'date'] : ['prohibited'],
        ]);
    }
}
