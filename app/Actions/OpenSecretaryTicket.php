<?php

namespace App\Actions;

use App\Models\Customer;
use App\Services\ZammadApiService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apre su Zammad il ticket dettato da un operatore d'ufficio al "segretario"
 * vocale: titolo e descrizione detti dall'operatore (la descrizione va nel
 * corpo del ticket), cliente cercato sul gestionale (primo contatto attivo
 * dell'organizzazione, come per l'assistente clienti) e modalità di intervento
 * (remoto: ticket aperto; in sede: in lavorazione). Il proprietario a voce
 * (nome cercato tra gli utenti Zammad) resta accettato ma facoltativo: il
 * segretario non lo chiede più. Non crea mai clienti o organizzazioni nuovi
 * su Zammad.
 */
class OpenSecretaryTicket
{
    public function __construct(private readonly ZammadApiService $zammad) {}

    /**
     * @return array{ticket_id: int, ticket_number: string|null, warnings: list<string>}|array{error: string}
     */
    public function __invoke(
        Customer $customer,
        string $title,
        ?string $ownerName,
        ?string $description = null,
        ?string $interventionMode = null,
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

        $contactId = $this->findContactId($organizationId);
        if ($contactId === null) {
            return ['error' => 'zammad_contact_not_found'];
        }

        $warnings = [];
        $config = config('services.voice_ai');

        $payload = [
            'title' => $title,
            'group' => $config['zammad_group'],
            'customer_id' => $contactId,
            'organization_id' => $organizationId,
            'priority' => $config['zammad_priority'],
            'state' => 'open',
            'article' => [
                'subject' => 'Ticket aperto dal segretario vocale',
                'body' => $title
                    .($description !== null ? "\n\n{$description}" : '')
                    ."\n\nCliente: {$customer->name}\nTicket aperto dal segretario vocale il ".now()->format('d/m/Y H:i').'.',
                'content_type' => 'text/plain',
                'type' => 'note',
                'sender' => 'Customer',
                'internal' => false,
            ],
        ];

        if ($ownerName !== null) {
            $owner = $this->zammad->searchUser($ownerName);
            if ($owner !== null) {
                $payload['owner_id'] = $owner['id'];
            } else {
                $warnings[] = 'owner_not_found';
            }
        }

        // Modalità scelta a voce ("remoto" | "in_sede"): campo multiselect, che
        // vuole una LISTA con la chiave dell'opzione (["0"] = Remoto, ["1"] = In
        // sede; un valore singolo o il testo verrebbero scartati o mostrati come
        // voce in più), e stato del ticket (remoto = aperto, in sede = in lavorazione).
        if ($interventionMode !== null) {
            $onSite = $interventionMode === 'in_sede';

            $modeField = $config['zammad_mode_field'] ?: $this->zammad->ticketAttributeName('Modalità intervento');
            $modeValue = $this->zammad->ticketAttributeOptionValue('Modalità intervento', $onSite ? 'In sede' : 'Remoto');
            if ($modeField !== null && $modeValue !== null) {
                $payload[$modeField] = [$modeValue];
            } else {
                $warnings[] = 'intervention_mode_not_set';
            }

            $payload['state'] = $onSite ? $config['state_on_site'] : $config['state_remote'];
        }

        try {
            $ticket = $this->zammad->createTicket($payload);
        } catch (Throwable $exception) {
            Log::warning('Apertura ticket dal segretario vocale fallita.', ['error' => $exception->getMessage()]);
            $ticket = null;
        }

        if (! $ticket || ! isset($ticket['id'])) {
            return ['error' => 'zammad_ticket_not_created'];
        }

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
    private function findContactId(int $organizationId): ?int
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
            Log::warning('Ricerca del contatto Zammad per il segretario vocale fallita.', [
                'organization_id' => $organizationId,
                'error' => $exception->getMessage(),
            ]);
        }

        return null;
    }
}
