<?php

namespace App\Actions;

use App\Contracts\TicketDesk;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Support\NewTicket;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apre il ticket generato da una telefonata dell'assistente vocale:
 * tipologia e assegnatario fissi (da config), intervento da remoto e la
 * trascrizione allegata come file di testo.
 */
class OpenVoiceTicket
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
        ?CustomerSite $site,
        string $summary,
        string $transcript,
        bool $isGeneralInternetOutage,
        ?string $origin = null,
    ): array {
        if ($this->desk === null) {
            return ['error' => 'ticketing_not_available'];
        }

        $assigneeName = (string) config('services.voice_ai.ticket_assignee');
        $assignee = $assigneeName !== '' ? ($this->findOperator)($assigneeName) : null;

        try {
            $result = $this->desk->open(new NewTicket(
                title: $this->title($customer, $site, $isGeneralInternetOutage, $origin),
                description: $summary."\n\nTicket aperto automaticamente dall'assistente vocale.",
                channel: 'voice',
                customer: $customer,
                site: $site,
                assignee: $assignee,
                type: config('services.voice_ai.ticket_type'),
                interventionMode: 'remote',
                textAttachment: [
                    'name' => 'trascrizione-chiamata-'.now()->format('Ymd-His').'.txt',
                    'content' => $transcript,
                ],
            ));
        } catch (Throwable $exception) {
            Log::warning('Apertura ticket da chiamata AI fallita.', ['error' => $exception->getMessage()]);

            return ['error' => 'ticket_not_created'];
        }

        if ($assigneeName !== '' && $assignee === null) {
            $result['warnings'][] = 'owner_not_found';
        }

        return $result;
    }

    private function title(Customer $customer, ?CustomerSite $site, bool $isGeneralInternetOutage, ?string $origin): string
    {
        $subject = $isGeneralInternetOutage ? 'Problema internet' : 'Richiesta assistenza';
        $place = $site?->name ?: $site?->city;
        $tag = $origin === 'operatore' ? 'chiamata registrata' : 'chiamata AI';

        return trim("{$subject} ({$tag}) - {$customer->name}".($place ? " - {$place}" : ''));
    }
}
