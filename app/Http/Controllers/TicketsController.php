<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTicketArticleRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Models\Customer;
use App\Services\ZammadApiService;
use App\Services\ZammadTicketCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class TicketsController extends Controller
{
    public function __construct(private readonly ZammadApiService $zammad, private readonly ZammadTicketCache $cache) {}

    public function index(Request $request): View
    {
        $tickets = collect();
        $metadata = $this->emptyMetadata();
        $connectionError = null;
        $staleSince = null;

        if (! $this->zammad->isConfigured()) {
            $connectionError = 'Zammad non è configurato. Imposta ZAMMAD_URL e ZAMMAD_API_TOKEN sul server.';
        } else {
            $ticketData = $this->cache->tickets((int) $request->integer('page', 1));
            $metadataData = $this->cache->metadata();
            $tickets = collect($ticketData->data);
            $metadata = $metadataData->isAvailable ? $metadataData->data : $metadata;

            if (! $ticketData->isAvailable) {
                $connectionError = 'Zammad non è raggiungibile in questo momento e non ci sono dati salvati.';
            } elseif ($ticketData->isStale || $metadataData->isStale) {
                $staleSince = $ticketData->fetchedAt;
            }
        }

        $customers = Customer::query()->orderBy('name')->get();
        $selectedCustomer = $request->filled('customer_id')
            ? $customers->firstWhere('id', (int) $request->integer('customer_id'))
            : null;
        if ($selectedCustomer !== null) {
            $tickets = $selectedCustomer->zammad_organization_id
                ? $tickets->where('organization_id', $selectedCustomer->zammad_organization_id)
                : collect();
        }

        $search = mb_strtolower(trim((string) $request->string('search')));
        if ($search !== '') {
            $tickets = $tickets->filter(fn (array $ticket): bool => str_contains(
                mb_strtolower(($ticket['number'] ?? '').' '.($ticket['title'] ?? '')),
                $search,
            ));
        }

        if ($request->filled('state_id')) {
            $tickets = $tickets->where('state_id', (int) $request->integer('state_id'));
        }

        return view('tickets.index', [
            'tickets' => $tickets->sortByDesc('updated_at')->values(),
            'customers' => $customers,
            'customersByZammadOrganizationId' => $customers
                ->whereNotNull('zammad_organization_id')
                ->keyBy('zammad_organization_id'),
            'metadata' => $metadata,
            'maps' => $this->metadataMaps($metadata),
            'connectionError' => $connectionError,
            'staleSince' => $staleSince,
        ]);
    }

    public function store(StoreTicketRequest $request): RedirectResponse
    {
        // Un cliente del gestionale è facoltativo (StoreTicketRequest lo
        // richiede solo se manca 'customer_email'): un ticket può
        // riguardare anche chi non è ancora un cliente registrato.
        $customer = $request->filled('customer_id')
            ? Customer::query()->findOrFail($request->integer('customer_id'))
            : null;

        $email = $customer ? $customer->email : $request->string('customer_email')->toString();
        if (blank($email)) {
            return back()->withInput()->withErrors(['customer_id' => 'Il cliente deve avere un indirizzo email per aprire un ticket Zammad, oppure inserisci un\'email a mano.']);
        }

        $organizationId = null;
        if ($customer) {
            $this->zammad->syncOrganization($customer);
            $customer->refresh();
            if (! $customer->zammad_organization_id) {
                return back()->withInput()->withErrors(['customer_id' => 'Il cliente non è ancora sincronizzato con Zammad. Controlla il token API e riprova.']);
            }
            $organizationId = $customer->zammad_organization_id;
        }

        try {
            $payload = [
                'title' => $request->string('title')->toString(),
                'group' => $request->string('group')->toString(),
                // "guess:" è il flusso ufficiale Zammad per creare/trovare
                // automaticamente il contatto cliente senza una seconda
                // chiamata API preventiva - funziona anche per un'email
                // mai vista prima da Zammad (nessun cliente collegato qui).
                'customer_id' => 'guess:'.$email,
                'priority' => $request->string('priority')->toString(),
                'state' => 'new',
                'article' => [
                    'subject' => $request->string('title')->toString(),
                    'body' => $request->string('body')->toString(),
                    'content_type' => 'text/plain',
                    'type' => 'note',
                    'sender' => 'Customer',
                    'internal' => $request->boolean('internal'),
                ],
            ];
            if ($organizationId !== null) {
                $payload['organization_id'] = $organizationId;
            }

            $ticket = $this->zammad->createTicket($payload);
        } catch (Throwable) {
            $ticket = null;
        }

        if (! $ticket || ! isset($ticket['id'])) {
            return back()->withInput()->withErrors(['ticket' => 'Zammad non ha creato il ticket. Controlla gruppo, cliente e token API.']);
        }

        return redirect()->route('tickets.show', $ticket['id'])->with('status', 'Ticket aperto correttamente.');
    }

    public function show(int $ticketId): View|RedirectResponse
    {
        try {
            $ticket = $this->zammad->ticket($ticketId);
            if ($ticket === null) {
                return redirect()->route('tickets.index')->withErrors(['ticket' => 'Ticket non trovato o non accessibile.']);
            }

            $metadata = $this->zammad->metadata();

            $organizationId = $ticket['organization_id'] ?? null;

            return view('tickets.show', [
                'ticket' => $ticket,
                'articles' => collect($this->zammad->articles($ticketId))->sortBy('created_at')->values(),
                'metadata' => $metadata,
                'maps' => $this->metadataMaps($metadata),
                'customer' => $organizationId
                    ? Customer::query()->where('zammad_organization_id', $organizationId)->first()
                    : null,
            ]);
        } catch (Throwable) {
            return redirect()->route('tickets.index')->withErrors(['ticket' => 'Zammad non è raggiungibile in questo momento.']);
        }
    }

    public function update(UpdateTicketRequest $request, int $ticketId): RedirectResponse
    {
        $payload = $request->safe()->only(['state', 'priority', 'group']);
        if ($request->filled('owner_id')) {
            $payload['owner_id'] = $request->integer('owner_id');
        }

        try {
            $updated = $this->zammad->updateTicket($ticketId, $payload);
        } catch (Throwable) {
            $updated = null;
        }

        return $updated
            ? back()->with('status', 'Ticket aggiornato.')
            : back()->withErrors(['ticket' => 'Impossibile aggiornare il ticket su Zammad.']);
    }

    public function storeArticle(StoreTicketArticleRequest $request, int $ticketId): RedirectResponse
    {
        try {
            $internal = $request->boolean('internal');
            $ticket = $this->zammad->ticket($ticketId);
            $customerContact = isset($ticket['customer_id'])
                ? $this->zammad->user((int) $ticket['customer_id'])
                : null;
            if (! $internal && blank($customerContact['email'] ?? null)) {
                return back()->withInput()->withErrors(['ticket' => 'Il contatto Zammad non ha un indirizzo email: usa una nota interna oppure completa il contatto.']);
            }

            $article = $this->zammad->createArticle($ticketId, [
                'subject' => $internal ? null : 'Re: '.($ticket['title'] ?? 'Ticket'),
                'body' => $request->string('body')->toString(),
                'content_type' => 'text/plain',
                'type' => $internal ? 'note' : 'email',
                'sender' => 'Agent',
                'internal' => $internal,
                'to' => $internal ? null : $customerContact['email'],
                'time_unit' => $request->filled('time_unit') ? (string) $request->input('time_unit') : null,
            ]);
        } catch (Throwable) {
            $article = null;
        }

        return $article
            ? back()->with('status', 'Risposta aggiunta al ticket.')
            : back()->withErrors(['ticket' => 'Impossibile aggiungere la risposta su Zammad.']);
    }

    /** @return array{groups: array<int, mixed>, states: array<int, mixed>, priorities: array<int, mixed>, users: array<int, mixed>} */
    private function emptyMetadata(): array
    {
        return ['groups' => [], 'states' => [], 'priorities' => [], 'users' => []];
    }

    /** @param array<string, array<int, array<string, mixed>>> $metadata
     * @return array<string, array<int, string>>
     */
    private function metadataMaps(array $metadata): array
    {
        return [
            'groups' => collect($metadata['groups'])->pluck('name', 'id')->all(),
            'states' => collect($metadata['states'])->pluck('name', 'id')->all(),
            'priorities' => collect($metadata['priorities'])->pluck('name', 'id')->all(),
            'users' => collect($metadata['users'])->mapWithKeys(fn (array $user): array => [
                $user['id'] => trim(($user['firstname'] ?? '').' '.($user['lastname'] ?? '')) ?: ($user['login'] ?? 'Utente'),
            ])->all(),
        ];
    }
}
