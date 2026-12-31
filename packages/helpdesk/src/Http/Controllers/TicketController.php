<?php

namespace Modules\Helpdesk\Http\Controllers;

use App\Contracts\AiAssistant;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\RecordActivity;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Helpdesk\Http\Requests\TicketRequest;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Models\TicketType;
use Modules\Helpdesk\Support\Contact;
use Modules\Helpdesk\Support\TicketPresenter;
use Modules\Helpdesk\Support\TicketService;

class TicketController extends Controller
{
    /** Oltre questo numero la board non è più leggibile: si passa all'elenco o ai filtri. */
    private const BOARD_LIMIT = 300;

    /** I ticket chiusi restano sulla board per questi giorni, poi solo nell'elenco. */
    private const CLOSED_ON_BOARD_DAYS = 14;

    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketPresenter $presenter,
    ) {}

    public function index(Request $request): View
    {
        return $this->page($request, null);
    }

    public function show(Request $request, Ticket $ticket): View
    {
        return $this->page($request, $ticket);
    }

    public function board(Request $request): JsonResponse
    {
        $query = $this->search($request);

        // La stessa ricerca dell'elenco, ma i chiusi solo se recenti.
        $query->where(fn (Builder $visible) => $visible
            ->whereHas('stage', fn (Builder $stage) => $stage->whereIn('category', Stage::ACTIVE))
            ->orWhere('stage_changed_at', '>=', now()->subDays(self::CLOSED_ON_BOARD_DAYS)));

        $total = $query->count();
        $tickets = $query->with(TicketPresenter::SUMMARY_RELATIONS)->orderByRaw($this->priorityOrder())->orderBy('created_at')->limit(self::BOARD_LIMIT)->get();

        return response()->json(['tickets' => $tickets->map($this->presenter->summary(...)), 'total' => $total]);
    }

    public function list(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sort' => ['nullable', Rule::in(['updated_at', 'created_at', 'priority', 'resolution_due_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'status' => ['nullable', Rule::in(['active', 'closed', 'all'])],
        ]);
        $direction = $data['direction'] ?? 'desc';

        $query = $this->search($request);
        match ($data['status'] ?? 'active') {
            'active' => $query->active(),
            'closed' => $query->whereHas('stage', fn (Builder $stage) => $stage->whereNotIn('category', Stage::ACTIVE)),
            default => null,
        };

        match ($data['sort'] ?? 'updated_at') {
            // "desc" mette prima i più urgenti.
            'priority' => $query->orderByRaw($this->priorityOrder().($direction === 'desc' ? '' : ' desc')),
            'resolution_due_at' => $query->orderByRaw('resolution_due_at is null')->orderBy('resolution_due_at', $direction),
            default => $query->orderBy($data['sort'] ?? 'updated_at', $direction),
        };

        $page = $query->orderByDesc('id')->with(TicketPresenter::SUMMARY_RELATIONS)->paginate(50);

        return response()->json([
            'tickets' => $page->getCollection()->map($this->presenter->summary(...)),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function detail(Request $request, Ticket $ticket): JsonResponse
    {
        return $this->respond($request, $ticket);
    }

    public function store(TicketRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = isset($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;

        // I recapiti dell'anagrafica completano quelli non indicati a mano.
        $data['contact_email'] ??= Contact::firstEmail($customer?->email);
        $data['contact_phone'] ??= $customer?->phone;

        return $this->respond($request, $this->tickets->open($data, $request->user()));
    }

    public function update(TicketRequest $request, Ticket $ticket): JsonResponse
    {
        return $this->respond($request, $this->tickets->update($ticket, $request->validated(), $request->user()));
    }

    /** Ricerca clienti per il modulo di apertura, con sedi e servizi. */
    public function customers(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'id' => ['nullable', 'integer']]);

        $customers = Customer::query()
            ->when($request->filled('id'), fn (Builder $query) => $query->whereKey($request->integer('id')))
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $like = '%'.addcslashes($request->string('q')->toString(), '%_\\').'%';
                $query->where(fn (Builder $match) => $match->whereLike('name', $like)->orWhereLike('code', $like));
            })
            ->with(['sites.assignments.servicePlan:id,name'])
            ->orderBy('name')->limit(12)->get();

        return response()->json(['customers' => $customers->map(fn (Customer $customer): array => [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => Contact::firstEmail($customer->email),
            'phone' => $customer->phone,
            'sites' => $customer->sites->map(fn (CustomerSite $site): array => [
                'id' => $site->id,
                'name' => $site->name ?: ($site->fullAddress() ?? "Sede {$site->id}"),
                'services' => $site->assignments->map(fn (SiteAssignment $service): array => [
                    'id' => $service->id,
                    'name' => $service->servicePlan?->name ?? $service->label ?? $service->service_type,
                ]),
            ]),
        ])]);
    }

    private function page(Request $request, ?Ticket $ticket): View
    {
        $user = $request->user();

        return view('helpdesk::tickets.index', ['ticket' => $ticket, 'config' => [
            'baseUrl' => route('tickets.index'),
            'ticketId' => $ticket?->id,
            'userId' => $user->id,
            'can' => [
                'create' => $user->can('tickets.create'),
                'update' => $user->can('tickets.update'),
                'reply' => $user->can('tickets.reply'),
                'workOrders' => $user->can('tickets.update') && $user->can('work_orders.assign'),
                'ai' => app()->bound(AiAssistant::class) && $user->can('tickets.reply') && $user->can('ai.use') && app(AiAssistant::class)->isReady(),
            ],
            'stages' => Stage::query()->orderBy('position')->orderBy('id')->get(['id', 'name', 'category']),
            'teams' => Team::query()->with('members:id')->orderBy('name')->get()->map(fn (Team $team): array => [
                'id' => $team->id, 'name' => $team->name, 'active' => $team->is_active, 'members' => $team->members->modelKeys(),
            ]),
            'types' => TicketType::query()->orderBy('name')->get(['id', 'name']),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'priorities' => $this->options(Ticket::PRIORITIES),
            'interventionModes' => $this->options(Ticket::INTERVENTION_MODES),
            'activityTypes' => $this->options(RecordActivity::TYPES),
            'filterCustomer' => Customer::query()->find($request->integer('customer_id'))?->only(['id', 'name']),
        ]]);
    }

    /** Filtri comuni a board ed elenco. */
    private function search(Request $request): Builder
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['nullable', Rule::in(['mine', 'unassigned', 'late'])],
            'team_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
            'type_id' => ['nullable', 'integer'],
            'priority' => ['nullable', Rule::in(array_keys(Ticket::PRIORITIES))],
            'customer_id' => ['nullable', 'integer'],
        ]);

        $query = Ticket::query()->filtered($data['filter'] ?? null, $request->user());

        foreach (['team_id', 'assignee_id', 'type_id', 'priority', 'customer_id'] as $field) {
            $query->when($data[$field] ?? null, fn (Builder $q, mixed $value) => $q->where($field, $value));
        }

        return $query->when($data['q'] ?? null, function (Builder $q, string $text): void {
            $like = '%'.addcslashes($text, '%_\\').'%';
            $q->where(fn (Builder $match) => $match
                ->whereLike('number', $like)
                ->orWhereLike('title', $like)
                ->orWhereLike('contact_name', $like)
                ->orWhereHas('customer', fn (Builder $customer) => $customer->whereLike('name', $like)));
        });
    }

    private function priorityOrder(): string
    {
        return "case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end";
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{id: string, name: string}>
     */
    private function options(array $labels): array
    {
        return array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($labels), $labels);
    }

    private function respond(Request $request, Ticket $ticket): JsonResponse
    {
        return response()->json(['ticket' => $this->presenter->detail($ticket->fresh(), $request->user())]);
    }
}
