<?php

namespace Modules\CrmPipeline\Http\Controllers;

use App\Actions\FindCustomerByPhone;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\RecordActivity;
use App\Models\User;
use App\Support\Visibility\RecordVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\CrmPipeline\Http\Requests\StoreLeadRequest;
use Modules\CrmPipeline\Http\Requests\UpdateLeadRequest;
use Modules\CrmPipeline\Models\CrmStage;
use Modules\CrmPipeline\Models\Lead;
use Modules\CrmPipeline\Models\LeadActivity;
use Modules\CrmPipeline\Support\LeadMerger;
use Modules\CrmPipeline\Support\LeadPresenter;

/**
 * Pipeline commerciale: board a colonne per fase (configurabili, più vinta e
 * persa). Ognuno vede i lead che i suoi permessi gli consentono. Un lead non diventa mai un Customer da solo -
 * la conversione è un'azione esplicita (convert()) che crea il cliente e
 * collega il lead, per avere sempre tracciabilità di "da dove viene questo
 * cliente".
 */
class LeadController extends Controller
{
    private const COMMON_LOST_REASONS = ['Prezzo troppo alto', 'Scelto un concorrente', 'Nessun budget', 'Non risponde più', 'Non adatto a noi'];

    public function __construct(
        private readonly RecordVisibility $visibility,
        private readonly LeadPresenter $presenter,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $ids = $this->visibility->userIds($user, 'leads');

        return view('crm-pipeline::leads.index', [
            'config' => [
                'baseUrl' => route('leads.index'),
                'userId' => $user->id,
                // A chi si può affidare un lead: solo persone di cui si vede il lavoro.
                'owners' => User::query()->when($ids !== null, fn ($query) => $query->whereKey($ids))
                    ->orderBy('name')->get(['id', 'name']),
                'activityTypes' => RecordActivity::TYPES,
                'can' => [
                    'create' => $user->can('leads.create'),
                    'edit' => $user->can('leads.edit'),
                    'convert' => $user->can('leads.convert'),
                    'delete' => $user->can('leads.delete'),
                    'configure' => $user->can('leads.configure'),
                    'quote' => $user->can('leads.convert') && $user->can('documents.create'),
                    'unassigned' => $user->can('leads.view_team') || $user->can('leads.view_all'),
                ],
            ],
        ]);
    }

    /** Dati della board, caricati dalla pagina dopo il primo disegno. */
    public function board(Request $request): JsonResponse
    {
        $leads = $this->visibility->scope(Lead::query(), $request->user(), 'leads')
            ->with(['owner:id,name', 'nextTodo'])
            ->withCount('activities')
            ->orderByDesc('stage_changed_at')
            ->get();

        return response()->json([
            'leads' => $leads->map($this->presenter->present(...)),
            'stages' => CrmStage::query()->ordered()->get(['id', 'key', 'name', 'probability', 'kind']),
            // I motivi di perdita già usati, poi quelli più comuni: un tocco invece di riscriverli.
            'lost_reasons' => $leads->pluck('lost_reason')->filter(fn (?string $reason): bool => filled($reason) && mb_strlen($reason) <= 80)
                ->concat(self::COMMON_LOST_REASONS)->unique()->take(8)->values(),
        ]);
    }

    public function duplicates(Request $request, Lead $lead, LeadMerger $merger): JsonResponse
    {
        $found = $merger->duplicates($lead, $this->visibility->scope(Lead::query(), $request->user(), 'leads'));

        return response()->json(['duplicates' => $found->map(fn (Lead $other): array => [
            'id' => $other->id, 'company_name' => $other->company_name, 'contact_name' => $other->contact_name,
            'email' => $other->email, 'phone' => $other->phone, 'converted' => $other->isConverted(),
        ])]);
    }

    public function merge(Request $request, Lead $lead, LeadMerger $merger): JsonResponse
    {
        $data = $request->validate(['duplicate_id' => ['required', 'integer']]);

        // Si uniscono solo lead che si vedono e che risultano davvero doppi.
        $duplicate = $merger->duplicates($lead, $this->visibility->scope(Lead::query(), $request->user(), 'leads'))
            ->firstWhere('id', (int) $data['duplicate_id']);
        abort_if($duplicate === null, 404);

        if ($duplicate->isConverted()) {
            return response()->json(['message' => 'Un lead già convertito non si può assorbire: apri quello e unisci da lì.'], 422);
        }

        $merger->merge($lead, $duplicate, $request->user());

        return response()->json(['lead' => $this->presenter->present($lead->refresh()), 'removed' => $duplicate->id]);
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
        $data['stage'] = CrmStage::firstOpen()->key;
        $data['stage_changed_at'] = now();
        $data['owner_id'] = $data['owner_id'] ?? $request->user()->id;

        $duplicate = $this->duplicateOf($data);
        $lead = Lead::query()->create($data);

        if ($request->expectsJson()) {
            return response()->json(['lead' => $this->presenter->present($lead), 'warning' => $duplicate]);
        }

        return redirect()->route('leads.index')->with('status', 'Lead creato.'.($duplicate === null ? '' : " {$duplicate}"));
    }

    public function update(UpdateLeadRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        // Senza la squadra non si vedono i lead senza responsabile: toglierlo farebbe sparire il lead.
        if (array_key_exists('owner_id', $data) && $data['owner_id'] === null
            && ! $request->user()->can('leads.view_team') && ! $request->user()->can('leads.view_all')) {
            unset($data['owner_id']);
        }

        $lead->update($data);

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
            'stage' => ['required', 'string', Rule::exists('crm_stages', 'key')],
            'lost_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['stage'] === 'won') {
            return $this->refuse($request, 'Per segnare un lead come vinto, usa "Converti in cliente".');
        }

        $names = CrmStage::query()->pluck('name', 'key');
        $previousStage = $names[$lead->stage] ?? $lead->stage;

        $lead->update([
            'stage' => $data['stage'],
            'stage_changed_at' => now(),
            'lost_reason' => $data['stage'] === 'lost' ? ($data['lost_reason'] ?? $lead->lost_reason) : $lead->lost_reason,
        ]);

        LeadActivity::query()->create([
            'lead_id' => $lead->id,
            'type' => 'stage_change',
            'content' => "Fase cambiata da «{$previousStage}» a «{$names[$data['stage']]}»".(filled($data['lost_reason'] ?? null) ? ": {$data['lost_reason']}" : '.'),
            'created_by' => $request->user()->id,
        ]);

        return $this->respond($request, $lead, 'Fase aggiornata.');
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

        // Un preventivo può aver già creato il cliente: non se ne fa un secondo.
        $customer = $lead->customer ?? $this->createCustomer($lead);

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
            return response()->json(['lead' => $this->presenter->present($lead)]);
        }

        return redirect()->route('clients.show', $customer)
            ->with('status', "Lead «{$lead->company_name}» convertito in cliente.");
    }

    /**
     * Preventivo dall'opportunità: collega (creandolo se serve) il cliente e
     * porta alla sua pagina dei preventivi. La fase del lead non cambia.
     */
    public function quote(Request $request, Lead $lead): JsonResponse
    {
        if ($lead->stage === CrmStage::LOST) {
            return response()->json(['message' => 'Questo lead è perso: non si possono fare preventivi.'], 422);
        }

        if ($lead->customer_id === null) {
            $lead->update(['customer_id' => $this->createCustomer($lead)->id]);
            LeadActivity::query()->create([
                'lead_id' => $lead->id,
                'type' => 'note',
                'content' => 'Scheda cliente creata per preparare il preventivo.',
                'created_by' => $request->user()->id,
            ]);
        }

        return response()->json(['url' => route('quotes.index', $lead->customer_id)]);
    }

    public function destroy(Request $request, Lead $lead): RedirectResponse|JsonResponse
    {
        abort_if($lead->isConverted(), 403, 'Un lead già convertito in cliente non può essere eliminato.');

        $lead->delete();

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('leads.index')->with('status', 'Lead eliminato.');
    }

    private function createCustomer(Lead $lead): Customer
    {
        return Customer::query()->create([
            'name' => $lead->company_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'status' => 'active',
        ]);
    }

    /** JSON per la board, redirect con messaggio per un normale invio di form. */
    /**
     * Avvisa (senza impedire) se email o telefono sono già di un lead o di un cliente.
     *
     * @param  array<string, mixed>  $data
     */
    private function duplicateOf(array $data): ?string
    {
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $phone = (string) ($data['phone'] ?? '');

        if ($email !== '' && Lead::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            return 'Attenzione: c’è già un lead con questa email.';
        }
        if ($email !== '' && Customer::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            return 'Attenzione: questa email è già di un cliente.';
        }
        if ($phone !== '' && app(FindCustomerByPhone::class)($phone)['status'] !== 'none') {
            return 'Attenzione: questo telefono è già di un cliente.';
        }

        return null;
    }

    private function respond(Request $request, Lead $lead, string $status): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['lead' => $this->presenter->present($lead)]);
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
}
