<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Services\ZammadApiService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apre su Zammad il ticket generato da una telefonata dell'assistente
 * vocale: gruppo, proprietario, priorità, stato, tipo ticket ("Internet") e
 * modalità intervento ("Remoto") fissi (da config), e la trascrizione
 * allegata come file di testo.
 *
 * Non crea mai clienti o organizzazioni nuovi su Zammad: il ticket viene
 * aperto su un contatto che esiste già nell'organizzazione del cliente.
 */
class OpenVoiceTicket
{
    public function __construct(private readonly ZammadApiService $zammad) {}

    /**
     * @return array{ticket_id: int, ticket_number: string|null, warnings: list<string>}|array{error: string}
     */
    public function __invoke(
        Customer $customer,
        ?CustomerSite $site,
        string $summary,
        string $transcript,
        bool $isGeneralInternetOutage,
        ?string $origin = null,
    ): array {
        if (! $this->zammad->isConfigured()) {
            return ['error' => 'zammad_not_configured'];
        }

        $this->zammad->syncOrganization($customer);
        $customer->refresh();
        if (! $customer->zammad_organization_id) {
            return ['error' => 'customer_not_synced_with_zammad'];
        }
        $organizationId = (int) $customer->zammad_organization_id;

        $contactId = $this->findContactId($customer, $organizationId);
        if ($contactId === null) {
            return ['error' => 'zammad_contact_not_found'];
        }

        $warnings = [];
        $config = config('services.voice_ai');

        $payload = [
            'title' => $this->title($customer, $site, $isGeneralInternetOutage, $origin),
            'group' => $config['zammad_group'],
            'customer_id' => $contactId,
            'organization_id' => $organizationId,
            'priority' => $config['zammad_priority'],
            'state' => 'open',
            'article' => [
                'subject' => 'Chiamata assistente vocale',
                'body' => $this->body($customer, $summary),
                'content_type' => 'text/plain',
                'type' => 'note',
                'sender' => 'Customer',
                'internal' => false,
                'attachments' => [[
                    'filename' => 'trascrizione-chiamata-'.now()->format('Ymd-His').'.txt',
                    'data' => base64_encode($transcript),
                    'mime-type' => 'text/plain',
                ]],
            ],
        ];

        $ownerId = $config['zammad_owner_id'] ? (int) $config['zammad_owner_id'] : $this->zammad->findUserId($config['zammad_owner_name']);
        if ($ownerId !== null) {
            $payload['owner_id'] = $ownerId;
        } else {
            $warnings[] = 'owner_not_found';
        }

        // Campi a scelta: Zammad vuole la chiave dell'opzione, non l'etichetta.
        $typeField = $config['zammad_type_field'] ?: $this->zammad->ticketAttributeName('Tipo ticket');
        if ($typeField !== null) {
            $typeValue = $this->zammad->ticketAttributeOptionValue('Tipo ticket', $config['ticket_type']);
            if ($typeValue === null) {
                $warnings[] = 'ticket_type_option_not_found';
                $typeValue = $config['ticket_type'];
            }
            $payload[$typeField] = $typeValue;
        } else {
            $warnings[] = 'ticket_type_field_not_found';
        }

        $modeField = $config['zammad_mode_field'] ?: $this->zammad->ticketAttributeName('Modalità intervento');
        if ($modeField !== null) {
            $modeValue = $this->zammad->ticketAttributeOptionValue('Modalità intervento', $config['intervention_mode']);
            if ($modeValue === null) {
                $warnings[] = 'intervention_mode_option_not_found';
                $modeValue = $config['intervention_mode'];
            }
            $payload[$modeField] = $modeValue;
        } else {
            $warnings[] = 'intervention_mode_field_not_found';
        }

        try {
            $ticket = $this->zammad->createTicket($payload);
        } catch (Throwable $exception) {
            Log::warning('Apertura ticket da chiamata AI fallita.', ['error' => $exception->getMessage()]);
            $ticket = null;
        }

        if (! $ticket || ! isset($ticket['id'])) {
            return ['error' => 'zammad_ticket_not_created'];
        }

        // Zammad deriva l'organizzazione del ticket da quella del contatto:
        // se non coincide, il contatto scelto non è di questa organizzazione.
        if ((int) ($ticket['organization_id'] ?? 0) !== $organizationId) {
            $warnings[] = 'organization_not_set';
        }

        return [
            'ticket_id' => (int) $ticket['id'],
            'ticket_number' => isset($ticket['number']) ? (string) $ticket['number'] : null,
            'warnings' => $warnings,
        ];
    }

    /**
     * Il contatto su cui aprire il ticket: il primo contatto attivo che
     * l'organizzazione ha già su Zammad (per ogni cliente ce n'è uno solo).
     */
    private function findContactId(Customer $customer, int $organizationId): ?int
    {
        try {
            $organization = $this->zammad->organization($organizationId) ?? [];

            foreach (array_map('intval', $organization['member_ids'] ?? []) as $memberId) {
                $user = $this->zammad->user($memberId);

                if (is_array($user) && isset($user['id']) && ($user['active'] ?? true)) {
                    return (int) $user['id'];
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Ricerca del contatto Zammad per la chiamata AI fallita.', [
                'customer_id' => $customer->id,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }

    private function title(Customer $customer, ?CustomerSite $site, bool $isGeneralInternetOutage, ?string $origin): string
    {
        $subject = $isGeneralInternetOutage ? 'Problema internet' : 'Richiesta assistenza';
        $place = $site?->name ?: $site?->city;
        $tag = $origin === 'operatore' ? 'chiamata registrata' : 'chiamata AI';

        return trim("{$subject} ({$tag}) - {$customer->name}".($place ? " - {$place}" : ''));
    }

    private function body(Customer $customer, string $summary): string
    {
        $lines = [$summary, '', 'Cliente: '.$customer->name];
        $lines[] = 'Ticket aperto automaticamente dall\'assistente vocale il '.now()->format('d/m/Y H:i').'.';

        return trim(implode("\n", $lines));
    }
}
