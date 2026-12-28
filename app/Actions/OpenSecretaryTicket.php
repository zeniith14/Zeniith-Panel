<?php

namespace App\Actions;

use App\Contracts\TicketDesk;
use App\Models\Customer;
use App\Support\NewTicket;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apre il ticket dettato da un operatore d'ufficio al "segretario" vocale:
 * titolo, descrizione e modalità di intervento detti a voce, cliente cercato
 * in anagrafica. L'assegnatario a voce è facoltativo.
 */
class OpenSecretaryTicket
{
    public function __construct(
        private readonly FindOperatorBySpokenName $findOperator,
        private readonly ?TicketDesk $desk = null,
    ) {}

    /**
     * @return array{ticket_id: int, ticket_number: string, warnings: list<string>}|array{error: string}
     */
    public function __invoke(
        Customer $customer,
        string $title,
        ?string $ownerName,
        ?string $description = null,
        ?string $interventionMode = null,
    ): array {
        if ($this->desk === null) {
            return ['error' => 'ticketing_not_available'];
        }

        $assignee = $ownerName !== null ? ($this->findOperator)($ownerName) : null;

        try {
            $result = $this->desk->open(new NewTicket(
                title: $title,
                description: trim(($description ?? '')."\n\nTicket aperto dal segretario vocale."),
                channel: 'voice',
                customer: $customer,
                assignee: $assignee,
                interventionMode: match ($interventionMode) {
                    'in_sede' => 'on_site',
                    'remoto' => 'remote',
                    default => null,
                },
            ));
        } catch (Throwable $exception) {
            Log::warning('Apertura ticket dal segretario vocale fallita.', ['error' => $exception->getMessage()]);

            return ['error' => 'ticket_not_created'];
        }

        if ($ownerName !== null && $assignee === null) {
            $result['warnings'][] = 'owner_not_found';
        }

        return $result;
    }
}
