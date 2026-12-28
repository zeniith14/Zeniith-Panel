<?php

namespace Modules\Helpdesk\Support;

use Modules\Helpdesk\Models\SlaPolicy;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Ticket;

/**
 * Tiene le scadenze di un ticket. Si calcolano sempre dall'apertura più il
 * tempo passato in pausa, così cambiare priorità o team non azzera il conto.
 * Modifica il ticket senza salvarlo.
 */
class SlaClock
{
    public function applyTargets(Ticket $ticket): void
    {
        $policy = SlaPolicy::for($ticket);
        $hours = WorkingHours::for($ticket->team);
        $start = $ticket->created_at ?? now();

        $ticket->first_response_due_at = $policy === null ? null : $hours->add($start, $policy->first_response_minutes);
        $ticket->resolution_due_at = $policy === null ? null : $hours->add($start, $policy->resolution_minutes + $ticket->sla_paused_minutes);
    }

    public function changeStage(Ticket $ticket, Stage $to): void
    {
        $now = now();
        $ticket->stage()->associate($to);
        $ticket->stage_changed_at = $now;

        if ($to->category !== 'open') {
            $ticket->sla_paused_at ??= $now;
        } elseif ($ticket->sla_paused_at !== null) {
            $ticket->sla_paused_minutes += WorkingHours::for($ticket->team)->minutesBetween($ticket->sla_paused_at, $now);
            $ticket->sla_paused_at = null;
            $this->applyTargets($ticket);
        }

        $ticket->resolved_at = $to->category === 'done' ? ($ticket->resolved_at ?? $now) : null;

        // Risolto senza aver mai risposto: la soluzione è la prima risposta.
        if ($to->category === 'done') {
            $ticket->first_responded_at ??= $now;
        }
    }
}
