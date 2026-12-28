<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWorkOrderRequest;
use App\Http\Requests\UpdateWorkOrderRequest;
use App\Http\Requests\UpdateWorkOrderStatusRequest;
use App\Http\Requests\UpdateWorkOrderZammadStateRequest;
use App\Http\Requests\WorkOrderListRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use App\Services\WorkOrderAuditLog;
use App\Services\WorkOrderListService;
use App\Services\WorkOrderVisibilityService;
use App\Support\Zammad\WorkOrderStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class WorkOrdersController extends Controller
{
    public function __construct(private readonly WorkOrderAuditLog $audit) {}

    public function index(WorkOrderListRequest $request, WorkOrderListService $list): View
    {
        $user = Auth::user();
        $filters = $request->validated();

        $workOrders = $list->query($user, $filters)->paginate(25)->withQueryString();

        return view('work-orders.index', [
            'workOrders' => $workOrders,
            'filters' => $filters,
            'kpis' => $list->kpis($user, $filters),
            'runningTimerIds' => WorkOrderTimeEntry::query()->where('user_id', $user->id)->whereNull('ended_at')->pluck('work_order_id')->all(),
            'canAssign' => $user->can('work_orders.assign'),
            'canMoveStatus' => $user->can('work_orders.move_status'),
            'canComplete' => $user->can('work_orders.complete'),
            'canDelete' => $user->can('work_orders.delete'),
            'canLog' => $user->can('work_orders.log'),
            'customerSites' => CustomerSite::query()
                ->with('customer:id,name')
                ->orderBy('customer_id')
                ->orderBy('name')
                ->get(),
            'customers' => Customer::query()->whereHas('sites.workOrders')->orderBy('name')->get(['id', 'name']),
            // Chiunque nel team può essere scelto come tecnico assegnatario -
            // non solo root, e non solo chi ha già un'azione "operativa": un
            // PM potrebbe voler assegnare a se stesso, o a un collega non
            // ancora configurato con permessi operativi.
            'assignableUsers' => User::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Vista calendario, separata dall'elenco (prima era una sezione
     * scrollabile nella stessa pagina, appesantiva la navigazione - vedi
     * sezione 11 della guida). Stessi ordini di lavoro visibili nell'elenco,
     * stessa regola di visibilità a cascata.
     */
    public function calendar(): View
    {
        $workOrders = $this->visibleWorkOrders()
            ->with(['site.customer', 'technician'])
            ->get();

        $colors = [
            'scheduled' => '#0284c7',   // sky-600
            'in_progress' => '#d97706', // amber-600
            'completed' => '#059669',   // emerald-600
            'cancelled' => '#8a90ab',   // ink-400
        ];

        $events = $workOrders->map(fn (WorkOrder $wo) => [
            'id' => $wo->id,
            'title' => $wo->title,
            'start' => $wo->scheduled_start->toIso8601String(),
            'end' => $wo->scheduled_end->toIso8601String(),
            'color' => $colors[$wo->status] ?? '#8a90ab',
            'extendedProps' => [
                'customer' => $wo->site?->customer?->name,
                'site' => $wo->site?->name,
                'technician' => $wo->technicianDisplayName(),
                'status' => $wo->status,
                'priority' => $wo->priority,
            ],
        ]);

        return view('work-orders.calendar', ['events' => $events]);
    }

    public function store(StoreWorkOrderRequest $request): RedirectResponse
    {
        $workOrder = WorkOrder::create([
            ...$request->validated(),
            // Chi crea l'ordine è, per definizione, chi lo ha assegnato -
            // vedi visibleWorkOrders(): è quello che lo rende visibile a
            // chi lo ha appena creato (altrimenti, con solo
            // work_orders.assign e nessun ordine ancora "suo", un
            // coordinatore non vedrebbe nemmeno quello che ha appena fatto).
            'assigned_by_id' => Auth::id(),
        ]);
        $this->audit->record($workOrder, 'created', ['title' => $workOrder->title, 'priority' => $workOrder->priority]);

        return redirect()
            ->route('work-orders.index')
            ->with('status', 'Ordine di lavoro creato correttamente.');
    }

    /**
     * Modifica i dettagli di un ordine già esistente (tecnico, data, sede,
     * titolo, priorità, descrizione) - funzionalità che prima non esisteva:
     * solo lo stato era modificabile via drag&drop, il resto era fissato
     * per sempre alla creazione.
     */
    public function update(UpdateWorkOrderRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->abortUnlessVisible($workOrder);

        $before = $workOrder->only(WorkOrderAuditLog::trackedFields());
        $workOrder->update([
            ...$request->validated(),
            'assigned_by_id' => Auth::id(),
        ]);
        $this->audit->recordChanges($workOrder, $before);

        return redirect()
            ->route('work-orders.index')
            ->with('status', 'Ordine di lavoro aggiornato correttamente.');
    }

    /**
     * Cambia lo stato di un ordine di lavoro (pulsanti espliciti nell'elenco:
     * "Segna in corso", "Segna completato", ecc. - non più drag&drop). Il
     * permesso richiesto non è fisso a livello di rotta (vedi
     * routes/web.php): dipende dallo stato di destinazione (e di partenza)
     * della richiesta - se lo spostamento tocca "completato" (in entrata o
     * in uscita) serve work_orders.complete, altrimenti work_orders.move_status.
     */
    public function updateStatus(UpdateWorkOrderStatusRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->abortUnlessVisible($workOrder);

        $newStatus = $request->validated('status');
        $touchesCompleted = $workOrder->status === 'completed' || $newStatus === 'completed';
        $requiredPermission = $touchesCompleted ? 'work_orders.complete' : 'work_orders.move_status';

        abort_unless(Auth::user()->can($requiredPermission), 403);

        $before = $workOrder->only(WorkOrderAuditLog::trackedFields());
        $workOrder->update($request->validated());
        $this->audit->recordChanges($workOrder, $before);

        return back()->with('status', 'Stato aggiornato.');
    }

    /** Elimina un ordine di lavoro senza ticket o con ticket annullato. */
    public function destroy(WorkOrder $workOrder): RedirectResponse
    {
        $this->abortUnlessVisible($workOrder);

        if (! $workOrder->isDeletable()) {
            return back()->with('delete_error', 'L\'ordine è collegato a un ticket Zammad non annullato: annulla prima il ticket.');
        }

        $workOrder->delete();

        return redirect()->route('work-orders.index')->with('status', 'Ordine di lavoro eliminato.');
    }

    /**
     * Cambia lo stato Zammad dell'ordine (tutti gli stati del ticket, anche
     * per riaprire un ordine chiuso o annullato). Lo stato "grosso" dell'ordine
     * lo aggiorna WorkOrderObserver e il ticket viene aggiornato in background.
     * Serve work_orders.complete se lo spostamento tocca chiuso/annullato/completato.
     */
    public function updateZammadState(UpdateWorkOrderZammadStateRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->abortUnlessVisible($workOrder);

        $newState = $request->validated('zammad_state');
        $closing = fn (string $state): bool => WorkOrderStates::statusFor($state) !== 'scheduled' && WorkOrderStates::statusFor($state) !== 'in_progress';
        $touchesClosed = $workOrder->status === 'completed' || $workOrder->status === 'cancelled' || $closing($newState);

        abort_unless(Auth::user()->can($touchesClosed ? 'work_orders.complete' : 'work_orders.move_status'), 403);

        $before = $workOrder->only(WorkOrderAuditLog::trackedFields());
        $workOrder->update(['zammad_state' => $newState]);
        $this->audit->recordChanges($workOrder, $before);

        return back()->with('status', 'Stato aggiornato.');
    }

    /**
     * Visibilità a cascata (vedi sezione 11 della guida) in stile Discord:
     * root vede tutto. Chiunque altro vede SEMPRE il proprio lavoro (ciò
     * che ha assegnato lui stesso, o ciò che gli è stato assegnato come
     * tecnico) più quello di chiunque abbia un'azione con "rango"
     * (position) più basso del proprio - il rango si decide riordinando
     * le azioni nella pagina "Azioni e permessi" (drag&drop), non nel
     * codice: nessun collegamento persona-per-persona da mantenere a
     * mano.
     *
     * Deliberato: "vedere" non richiede più di per sé un permesso
     * operativo (assign/move_status/complete) - un tecnico "junior" con
     * SOLO work_orders.view (nessun'altra azione) vede comunque i propri
     * interventi assegnati, semplicemente senza alcun pulsante per
     * agire su di essi (quei pulsanti restano gated separatamente, vedi
     * la vista). Chi può assegnare (`work_orders.assign`) vede anche il
     * "pool" di ordini non ancora assegnati da nessuno (compresi quelli
     * creati prima di questa funzionalità).
     */
    private function visibleWorkOrders(): Builder
    {
        return app(WorkOrderVisibilityService::class)->queryFor(Auth::user());
    }

    private function abortUnlessVisible(WorkOrder $workOrder): void
    {
        abort_unless(
            $this->visibleWorkOrders()->whereKey($workOrder->id)->exists(),
            404,
        );
    }
}
