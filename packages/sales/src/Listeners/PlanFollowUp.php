<?php

namespace Modules\Sales\Listeners;

use App\Events\ContractAccepted;
use App\Events\QuoteAccepted;
use App\Support\LocalDate;
use Modules\Sales\Models\AcceptanceLink;

/** Dopo un'accettazione mette in agenda, sul cliente, la cosa da fare. */
final class PlanFollowUp
{
    public function handle(QuoteAccepted|ContractAccepted $event): void
    {
        $document = $event->version->document;
        $link = AcceptanceLink::query()->where('document_version_id', $event->version->id)->whereNotNull('decided_at')->first();

        $document->customer?->activities()->create([
            'type' => 'todo',
            'summary' => ($event instanceof ContractAccepted ? 'Contratto' : 'Preventivo')." {$document->number} accettato: dare seguito",
            'due_date' => LocalDate::today(),
            'assigned_to_id' => $link?->created_by_id,
            'created_by_id' => $link?->created_by_id,
        ]);
    }
}
