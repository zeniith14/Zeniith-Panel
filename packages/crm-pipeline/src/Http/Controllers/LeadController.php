<?php

namespace Modules\CrmPipeline\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\CrmPipeline\Http\Requests\StoreLeadRequest;
use Modules\CrmPipeline\Http\Requests\UpdateLeadRequest;
use Modules\CrmPipeline\Models\Lead;
use Modules\CrmPipeline\Models\LeadActivity;

/**
 * Pipeline commerciale: board a colonne per stadio (nuovo, qualificato,
 * proposta, vinto, perso). Un lead non diventa mai un Customer da solo -
 * la conversione è un'azione esplicita (convert()) che crea il cliente e
 * collega il lead, per avere sempre tracciabilità di "da dove viene questo
 * cliente".
 */
class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('crm-pipeline::leads.index', [
            'config' => [
                'baseUrl' => route('leads.index'),
                'can' => [
                    'create' => $user->can('leads.create'),
                    'edit' => $user->can('leads.edit'),
                    'convert' => $user->can('leads.convert'),
                    'delete' => $user->can('leads.delete'),
                ],
            ],
        ]);
    }

    /** Dati della board, caricati dalla pagina dopo il primo disegno. */
    public function board(): JsonResponse
    {
        $leads = Lead::query()
            ->with('owner:id,name')
            ->withCount('activities')
            ->orderByDesc('stage_changed_at')
            ->get();

        return response()->json(['leads' => $leads->map($this->present(...))]);
    }

    public function activities(Lead $lead): JsonResponse
    {
        $activities = $lead->activities()->with('author:id,name')->latest('id')->get();

        return response()->json([
            'activities' => $activities->map(fn (LeadActivity $activity): array => [
                'id' => $activity->id,
                'type' => $activity->type,
                'content' => $activity->content,
                'author' => $activity->author?->name,
                'created_at' => $activity->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function store(StoreLeadRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $data['stage'] = 'new';
        $data['stage_changed_at'] = now();
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;

        $lead = Lead::query()->create($data);

        return $this->respond($request, $lead, 'Lead creato.');
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $lead->update($request->validated());

        return $this->respond($request, $lead, "Lead «{$lead->company_name}» aggiornato.");
    }

    /**
     * Sposta il lead a un altro stadio della pipeline (drag&drop sulla
     * board). "perso" richiede un motivo, serve a capire col tempo quali
     * sono le cause di perdita più comuni.
     */
    public function updateStage(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'stage' => ['required', 'string', 'in:'.implode(',', Lead::STAGES)],
            'lost_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['stage'] === 'won') {
            return $this->refuse($request, 'Per segnare un lead come vinto, usa "Converti in cliente".');
        }

        $previousStage = $lead->stage;

        $lead->update([
            'stage' => $data['stage'],
            'stage_changed_at' => now(),
            'lost_reason' => $data['stage'] === 'lost' ? ($data['lost_reason'] ?? $lead->lost_reason) : $lead->lost_reason,
        ]);

        LeadActivity::query()->create([
            'lead_id' => $lead->id,
            'type' => 'stage_change',
            'content' => "Stadio cambiato da «{$previousStage}» a «{$data['stage']}»".(filled($data['lost_reason'] ?? null) ? ": {$data['lost_reason']}" : '.'),
            'created_by' => $request->user()->id,
        ]);

        return $this->respond($request, $lead, 'Stadio aggiornato.');
    }

    public function addActivity(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
        ]);

        LeadActivity::query()->create([
            'lead_id' => $lead->id,
            'type' => 'note',
            'content' => $data['content'],
            'created_by' => $request->user()->id,
        ]);

        return $this->respond($request, $lead, 'Nota aggiunta.');
    }

    /**
     * Crea il Customer a partire dal lead e lo collega (customer_id,
     * converted_at). Il lead resta in archivio nella colonna "vinto" - non
     * sparisce, è lo storico di dove ha avuto origine il cliente.
     */
    public function convert(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        if (! $lead->isOpen()) {
            return $this->refuse($request, 'Questo lead è già chiuso (vinto o perso).');
        }

        $customer = Customer::query()->create([
            'name' => $lead->company_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'status' => 'active',
        ]);

        $lead->update([
            'stage' => 'won',
            'stage_changed_at' => now(),
            'customer_id' => $customer->id,
            'converted_at' => now(),
        ]);

        LeadActivity::query()->create([
            'lead_id' => $lead->id,
            'type' => 'stage_change',
            'content' => 'Convertito in cliente.',
            'created_by' => auth()->id(),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['lead' => $this->present($lead)]);
        }

        return redirect()->route('clients.show', $customer)
            ->with('status', "Lead «{$lead->company_name}» convertito in cliente.");
    }

    public function destroy(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        abort_if($lead->customer_id !== null, 403, 'Un lead già convertito in cliente non può essere eliminato.');

        $lead->delete();

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('leads.index')->with('status', 'Lead eliminato.');
    }

    /** JSON per la board, redirect con messaggio per un normale invio di form. */
    private function respond(Request $request, Lead $lead, string $status): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['lead' => $this->present($lead)]);
        }

        return redirect()->route('leads.index')->with('status', $status);
    }

    private function refuse(Request $request, string $error): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $error], 422);
        }

        return redirect()->route('leads.index')->with('error', $error);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Lead $lead): array
    {
        $lead->loadMissing('owner:id,name');

        if ($lead->activities_count === null) {
            $lead->loadCount('activities');
        }

        return [
            'id' => $lead->id,
            'company_name' => $lead->company_name,
            'contact_name' => $lead->contact_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'source' => $lead->source,
            'stage' => $lead->stage,
            'stage_changed_at' => $lead->stage_changed_at?->toIso8601String(),
            'estimated_value' => $lead->estimated_value === null ? null : (float) $lead->estimated_value,
            'expected_close_date' => $lead->expected_close_date?->toDateString(),
            'notes' => $lead->notes,
            'lost_reason' => $lead->lost_reason,
            'owner' => $lead->owner?->only(['id', 'name']),
            'customer_url' => $lead->customer_id ? route('clients.show', $lead->customer_id) : null,
            'activities_count' => $lead->activities_count,
        ];
    }
}
