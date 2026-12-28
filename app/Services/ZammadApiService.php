<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\Zammad\OrganizationMatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Wrapper per l'integrazione con Zammad (ticketing già in uso da Zeniith -
 * non ne creiamo uno nuovo). Prima cosa da sincronizzare: ogni Cliente del
 * gestionale deve avere la sua Organizzazione su Zammad.
 *
 * Stessa regola di ZabbixApiService: mai un'eccezione che risale fino alla
 * pagina. Se Zammad non è configurato o è irraggiungibile, la sincronizzazione
 * fallisce in silenzio (con un log) - creare/modificare un cliente nel
 * gestionale non deve MAI dipendere dalla disponibilità di Zammad.
 */
class ZammadApiService
{
    /** @var list<array<string, mixed>>|null */
    private ?array $organizationCache = null;

    /**
     * Per le sincronizzazioni in blocco: l'elenco delle organizzazioni si
     * legge una volta sola e ogni organizzazione creata viene aggiunta a
     * mano, cosi due clienti con lo stesso nome non ne creano due.
     */
    public function cacheOrganizations(): bool
    {
        $this->organizationCache = null;
        $this->organizationCache = $this->organizationsOrNull();

        return $this->organizationCache !== null;
    }

    public function isConfigured(): bool
    {
        return filled(config('services.zammad.url')) && filled(config('services.zammad.token'));
    }

    /**
     * Crea o aggiorna l'Organizzazione Zammad del cliente e salva il suo id
     * su Customer::zammad_organization_id. Non lancia mai eccezioni: se
     * fallisce, il cliente resta salvato lo stesso, semplicemente senza
     * sincronizzazione (riprovata al prossimo salvataggio).
     */
    public function syncOrganization(Customer $customer): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $payload = [
            'name' => $customer->name,
            'note' => $this->buildNote($customer),
            // Campi custom creati a mano su Zammad (Admin -> Object Manager
            // -> Organization) - i nomi interni degli attributi, non le
            // etichette mostrate nel form.
            'zn_danea_code' => $customer->danea_code,
            // Sede operativa: se il cliente non ne ha ancora una
            // configurata, operationalSite() ripiega da sola sulla sede
            // legale - mai un campo vuoto quando esiste almeno un indirizzo.
            'zn_sede_legale' => $customer->legalSite()?->fullAddress(),
            'zn_sede_operativa' => $customer->operationalSite()?->fullAddress(),
        ];

        try {
            if (! $customer->zammad_organization_id) {
                // Prima di creare, si cerca fra le organizzazioni già
                // esistenti (regole in OrganizationMatcher): un'esatta viene
                // solo collegata, senza riscriverla, per non sovrascrivere
                // note e campi già compilati lì. Con più corrispondenze, o
                // se l'elenco non è leggibile, NON si crea nulla: meglio un
                // cliente non ancora collegato che un duplicato.
                $organizations = $this->organizationCache ?? $this->organizationsOrNull();

                if ($organizations === null) {
                    return;
                }

                $matches = OrganizationMatcher::match($customer->name, $organizations)['exact'];

                if (count($matches) > 1) {
                    Log::warning('Più organizzazioni Zammad corrispondono al cliente: collegamento manuale necessario.', [
                        'customer_id' => $customer->id,
                        'organization_ids' => array_column($matches, 'id'),
                    ]);

                    return;
                }

                if (count($matches) === 1) {
                    $customer->forceFill([
                        'zammad_organization_id' => (int) $matches[0]['id'],
                        'zammad_synced_at' => now(),
                    ])->saveQuietly();

                    return;
                }
            }

            $response = $customer->zammad_organization_id
                ? $this->call('put', "organizations/{$customer->zammad_organization_id}", $payload)
                : $this->call('post', 'organizations', $payload);

            if ($response === null) {
                return;
            }

            if ($this->organizationCache !== null && isset($response['id'], $response['name'])) {
                $this->organizationCache[] = $response;
            }

            if (! $customer->zammad_organization_id && isset($response['id'])) {
                $this->createContactFor($customer, (int) $response['id']);
            }

            $customer->forceFill([
                'zammad_organization_id' => $response['id'] ?? $customer->zammad_organization_id,
                'zammad_synced_at' => now(),
            ])->saveQuietly();
        } catch (Throwable $exception) {
            Log::warning('Sincronizzazione organizzazione Zammad fallita.', [
                'customer_id' => $customer->id,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * Su un'organizzazione appena creata non c'e nessun utente: senza,
     * i ticket aperti dall'assistente vocale falliscono e a mano non si ha
     * un contatto da scegliere. Si crea un contatto
     * e l'email del cliente (anche da Danea): nome "Segreteria", cognome = ragione sociale. Se l'email manca o e gia usata
     * da un altro utente Zammad non si fa nulla: mai spostare un utente
     * esistente su un'altra organizzazione.
     */
    private function createContactFor(Customer $customer, int $organizationId): void
    {
        $payload = $this->contactPayload($customer);

        if ($payload === null) {
            return;
        }

        $this->createUser($payload + ['organization_id' => $organizationId, 'roles' => ['Customer']]);
    }

    /**
     * Tiene allineato il contatto "Segreteria" (creato da noi: nome
     * "Segreteria") con i dati attuali del cliente. Si tocca solo un utente
     * con quel nome dentro l'organizzazione del cliente: i contatti creati a
     * mano o con altri nomi non vengono mai modificati.
     */
    public function syncSecretaryContact(Customer $customer): void
    {
        if (! $this->isConfigured() || ! $customer->zammad_organization_id) {
            return;
        }

        $payload = $this->contactPayload($customer);

        if ($payload === null) {
            return;
        }

        try {
            $organization = $this->organization((int) $customer->zammad_organization_id);

            foreach (array_map('intval', $organization['member_ids'] ?? []) as $memberId) {
                $user = $this->user($memberId);

                if (is_array($user) && mb_strtolower(trim((string) ($user['firstname'] ?? ''))) === 'segreteria') {
                    $this->call('put', "users/{$memberId}", $payload);

                    return;
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Aggiornamento del contatto Segreteria su Zammad fallito.', [
                'customer_id' => $customer->id,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * Dati del contatto "Segreteria": null se il cliente non ha nessuna
     * email valida (senza email Zammad non crea l'utente).
     *
     * @return array<string, string>|null
     */
    private function contactPayload(Customer $customer): ?array
    {
        $profile = $customer->isRelation('daneaProfile') ? $customer->daneaProfile : null; // relazione fornita dal plugin danea-sync, se installato
        $email = self::firstValidEmail($customer->email) ?? self::firstValidEmail($profile?->email);

        if ($email === null) {
            return null;
        }

        return array_filter([
            'firstname' => 'Segreteria',
            'lastname' => $customer->name,
            'email' => $email,
            'phone' => $customer->phone ?: $profile?->phone ?: $profile?->mobile,
            'address' => $customer->operationalSite()?->fullAddress(),
        ], fn ($value): bool => filled($value));
    }

    /**
     * Tutte le organizzazioni Zammad (paginate), o null se una chiamata
     * fallisce: un elenco parziale farebbe credere che un'organizzazione
     * non esista e porterebbe a crearne un duplicato.
     *
     * @return list<array<string, mixed>>|null
     */
    public function organizationsOrNull(): ?array
    {
        $all = [];

        for ($page = 1; $page <= 50; $page++) {
            $batch = $this->call('get', 'organizations', ['page' => $page, 'per_page' => 100]);

            if ($batch === null) {
                return null;
            }

            $all = array_merge($all, array_values(array_filter($batch, 'is_array')));

            if (count($batch) < 100) {
                break;
            }
        }

        return $all;
    }

    /**
     * L'endpoint semplice "GET /tickets" NON va usato per un elenco vero:
     * la documentazione ufficiale di Zammad lo definisce esplicitamente
     * "solo per una panoramica veloce", senza un ordinamento affidabile né
     * una vera copertura di tutti i ticket - con centinaia/migliaia di
     * ticket nel sistema (verificato con dati reali: un'istanza con 1687
     * ticket annullati + 889 conclusi), la prima pagina poteva restituire
     * un lotto arbitrario di ticket vecchissimi, mai quelli davvero
     * recenti (bug reale, segnalato: l'elenco mostrava solo email di
     * backup automatiche di 9 mesi prima, mentre la coda vera di lavoro
     * aveva decine di ticket recenti). L'endpoint di ricerca (usato da
     * Zammad stesso per le sue viste) permette un ordinamento vero lato
     * server - "query=*" = tutti i ticket, non un testo da cercare.
     *
     * @return list<array<string, mixed>>
     */
    public function tickets(int $page = 1): array
    {
        return $this->ticketsOrNull($page) ?? [];
    }

    /**
     * Come tickets() ma distingue il fallimento della chiamata (null) da un
     * elenco realmente vuoto: serve alla cache per non sovrascrivere dati buoni.
     *
     * @return list<array<string, mixed>>|null
     */
    public function ticketsOrNull(int $page = 1): ?array
    {
        return $this->call('get', 'tickets/search', [
            'query' => '*',
            'sort_by' => 'updated_at',
            'order_by' => 'desc',
            'limit' => 100,
            'offset' => (max(1, $page) - 1) * 100,
        ]);
    }

    /** @return array<string, mixed>|null */
    public function ticket(int $ticketId): ?array
    {
        return $this->call('get', "tickets/{$ticketId}", []);
    }

    /**
     * Ticket con i nomi (stato, gruppo, proprietario, organizzazione) oltre agli id.
     *
     * @return array<string, mixed>|null
     */
    public function ticketExpanded(int $ticketId): ?array
    {
        return $this->call('get', "tickets/{$ticketId}", ['expand' => 'true']);
    }

    /**
     * Ultimi ticket modificati, con i nomi: serve al recupero periodico.
     *
     * @return list<array<string, mixed>>|null
     */
    public function recentTicketsExpanded(int $limit = 100): ?array
    {
        return $this->call('get', 'tickets/search', [
            'query' => '*',
            'sort_by' => 'updated_at',
            'order_by' => 'desc',
            'limit' => $limit,
            'expand' => 'true',
        ]);
    }

    /** Il primo contatto attivo che l'organizzazione ha già su Zammad. */
    public function firstActiveContactId(int $organizationId): ?int
    {
        $organization = $this->organization($organizationId) ?? [];

        foreach (array_map('intval', $organization['member_ids'] ?? []) as $memberId) {
            $user = $this->user($memberId);

            if (is_array($user) && isset($user['id']) && ($user['active'] ?? true)) {
                return (int) $user['id'];
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function user(int $userId): ?array
    {
        return $this->call('get', "users/{$userId}", []);
    }

    /** @return array<string, mixed>|null */
    public function organization(int $organizationId): ?array
    {
        return $this->call('get', "organizations/{$organizationId}", []);
    }

    /**
     * Su Danea il campo email puo contenere piu indirizzi ("a@x.it; b@x.it"):
     * Zammad ne vuole uno solo, si prende il primo valido.
     */
    public static function firstValidEmail(?string $value): ?string
    {
        foreach (preg_split('/[\s;,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Se l'elenco non e leggibile si considera "ha utenti": meglio non creare che duplicare. */
    public function organizationHasMembers(int $organizationId): bool
    {
        $organization = $this->organization($organizationId);

        return $organization === null || ($organization['member_ids'] ?? []) !== [];
    }

    /** @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public function createUser(array $payload): ?array
    {
        return $this->call('post', 'users', $payload);
    }

    /** @return list<array<string, mixed>> */
    public function articles(int $ticketId): array
    {
        return $this->call('get', "ticket_articles/by_ticket/{$ticketId}", []) ?? [];
    }

    /**
     * @return array{groups: list<array<string, mixed>>, states: list<array<string, mixed>>, priorities: list<array<string, mixed>>, users: list<array<string, mixed>>}|null
     */
    public function metadataOrNull(): ?array
    {
        $parts = [
            'groups' => $this->call('get', 'groups', []),
            'states' => $this->call('get', 'ticket_states', []),
            'priorities' => $this->call('get', 'ticket_priorities', []),
            'users' => $this->call('get', 'users', ['per_page' => 100]),
        ];

        return in_array(null, $parts, true) ? null : $parts;
    }

    /** @return array{groups: list<array<string, mixed>>, states: list<array<string, mixed>>, priorities: list<array<string, mixed>>, users: list<array<string, mixed>>} */
    public function metadata(): array
    {
        return [
            'groups' => $this->call('get', 'groups', []) ?? [],
            'states' => $this->call('get', 'ticket_states', []) ?? [],
            'priorities' => $this->call('get', 'ticket_priorities', []) ?? [],
            'users' => $this->call('get', 'users', ['per_page' => 100]) ?? [],
        ];
    }

    /**
     * Definizione di un campo personalizzato del ticket (nome interno da usare
     * nel payload API e, se è un campo a scelta, elenco chiave => etichetta
     * delle opzioni), cercata per etichetta mostrata nel form (es. "Tipo
     * ticket"). Si tiene in cache pochi minuti: cambia di rado, ma un'opzione
     * aggiunta a mano deve essere trovata senza aspettare a lungo.
     *
     * @return array{name: string, options: array<string, string>|null}|null
     */
    public function ticketAttribute(string $label): ?array
    {
        $cacheKey = 'zammad.ticket_attribute_v2.'.md5(mb_strtolower($label));
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $attributes = $this->call('get', 'object_manager_attributes', []) ?? [];
        foreach ($attributes as $attribute) {
            if (($attribute['object'] ?? null) === 'Ticket'
                && mb_strtolower(trim((string) ($attribute['display'] ?? ''))) === mb_strtolower(trim($label))
                && filled($attribute['name'] ?? null)) {
                $definition = [
                    'name' => $attribute['name'],
                    'options' => $this->normalizeOptions($attribute['data_option']['options'] ?? null),
                ];
                Cache::put($cacheKey, $definition, now()->addMinutes(10));

                return $definition;
            }
        }

        return null;
    }

    /** Nome interno di un campo personalizzato del ticket, cercato per etichetta. */
    public function ticketAttributeName(string $label): ?string
    {
        return $this->ticketAttribute($label)['name'] ?? null;
    }

    /**
     * Valore da mandare per scegliere l'opzione "$wanted" in un campo a scelta.
     * Zammad salva la CHIAVE dell'opzione, non la sua etichetta: mandando il
     * testo mostrato nel form il campo resterebbe vuoto. Se il campo non ha un
     * elenco di opzioni (testo libero) il valore è il testo stesso; null se ha
     * delle opzioni ma nessuna corrisponde.
     */
    public function ticketAttributeOptionValue(string $label, string $wanted): ?string
    {
        $options = $this->ticketAttribute($label)['options'] ?? null;
        if ($options === null) {
            return $wanted;
        }

        $needle = mb_strtolower(trim($wanted));
        foreach ($options as $key => $display) {
            if (mb_strtolower(trim($display)) === $needle || mb_strtolower(trim((string) $key)) === $needle) {
                return (string) $key;
            }
        }

        return null;
    }

    /**
     * Opzioni di un campo a scelta come chiave => etichetta. Zammad le dà come
     * mappa {chiave: etichetta} oppure come elenco di {value, name}.
     *
     * @return array<string, string>|null
     */
    private function normalizeOptions(mixed $options): ?array
    {
        if (! is_array($options)) {
            return null;
        }

        $normalized = [];
        foreach ($options as $key => $option) {
            if (is_array($option)) {
                if (isset($option['value'])) {
                    $normalized[(string) $option['value']] = (string) ($option['name'] ?? $option['value']);
                }

                continue;
            }

            $normalized[(string) $key] = (string) $option;
        }

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Id dell'utente Zammad (attivo) il cui nome, cognome, login o email
     * corrisponde al testo cercato - usato per assegnare il proprietario dei
     * ticket aperti dall'assistente vocale.
     */
    public function findUserId(string $name): ?int
    {
        return $this->searchUser($name)['id'] ?? null;
    }

    /**
     * Utente Zammad (attivo) il cui nome, cognome, login o email corrisponde
     * al testo cercato, con id e nome leggibile - usato per assegnare i
     * ticket a un operatore scelto a voce (segretario) o per proprietario
     * (assistente vocale clienti).
     *
     * @return array{id: int, name: string}|null
     */
    public function searchUser(string $name): ?array
    {
        $cacheKey = 'zammad.user.'.md5(mb_strtolower($name));
        if (($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $needle = mb_strtolower(trim($name));
        $users = $this->call('get', 'users/search', ['query' => $name, 'limit' => 20]) ?? [];
        foreach ($users as $user) {
            $fullName = trim(($user['firstname'] ?? '').' '.($user['lastname'] ?? ''));
            $haystack = mb_strtolower(implode(' ', [$fullName, $user['login'] ?? '', $user['email'] ?? '']));
            if (($user['active'] ?? true) && str_contains($haystack, $needle)) {
                $found = ['id' => (int) $user['id'], 'name' => $fullName ?: ($user['login'] ?? '')];
                Cache::put($cacheKey, $found, now()->addDay());

                return $found;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function createTicket(array $payload): ?array
    {
        return $this->call('post', 'tickets', $payload);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function updateTicket(int $ticketId, array $payload): ?array
    {
        return $this->call('put', "tickets/{$ticketId}", $payload);
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function createArticle(int $ticketId, array $payload): ?array
    {
        return $this->call('post', 'ticket_articles', ['ticket_id' => $ticketId, ...$payload]);
    }

    /**
     * Numero, email, partita IVA/codice fiscale: quello che serve a un
     * operatore Zammad per riconoscere/contattare il cliente senza dover
     * aprire il gestionale.
     */
    private function buildNote(Customer $customer): string
    {
        $lines = array_filter([
            $customer->vat_number ? "P.IVA/CF: {$customer->vat_number}" : null,
            $customer->email ? "Email: {$customer->email}" : null,
            $customer->phone ? "Telefono: {$customer->phone}" : null,
        ]);

        return implode("\n", $lines);
    }

    /** @param  array<string, mixed>  $payload */
    private function call(string $method, string $path, array $payload): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $url = rtrim((string) config('services.zammad.url'), '/').'/api/v1/'.$path;
        $requestId = (string) Str::uuid();
        $verifyCertificate = config('services.zammad.verify_ssl', true);
        $certificateAuthorityPath = config('services.zammad.ca_path');
        $verifyOption = $verifyCertificate && filled($certificateAuthorityPath)
            ? $certificateAuthorityPath
            : $verifyCertificate;

        // Zammad vuole l'header "Authorization: Token token=XXXX" (senza
        // spazio dopo "token="): withToken() di Laravel scriverebbe invece
        // "{$type} {$token}", con uno spazio di troppo.
        //
        try {
            $response = Http::withHeaders(['Authorization' => 'Token token='.config('services.zammad.token')])
                ->acceptJson()
                ->withOptions(['verify' => $verifyOption])
                ->connectTimeout(5)
                ->timeout(15)
                ->{$method}($url, $payload);
        } catch (Throwable $exception) {
            Log::warning('Chiamata Zammad non riuscita.', [
                'request_id' => $requestId,
                'action' => strtoupper($method).' '.$path,
                'exception' => $exception::class,
            ]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('Zammad ha risposto con un errore.', [
                'request_id' => $requestId,
                'action' => strtoupper($method).' '.$path,
                'status' => $response->status(),
            ]);

            return null;
        }

        return $response->json();
    }
}
