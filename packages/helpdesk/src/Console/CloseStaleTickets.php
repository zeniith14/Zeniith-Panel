<?php

namespace Modules\Helpdesk\Console;

use Illuminate\Console\Command;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Support\TicketService;

/** Chiude i ticket che aspettano il cliente da più giorni di quanto il team ha deciso. */
class CloseStaleTickets extends Command
{
    protected $signature = 'helpdesk:close-stale';

    protected $description = 'Chiude i ticket fermi in attesa del cliente, per i team che lo hanno scelto.';

    public function handle(TicketService $tickets): int
    {
        $done = Stage::first('done');
        $closed = 0;

        foreach (Team::query()->whereNotNull('auto_close_days')->get() as $team) {
            Ticket::query()->where('team_id', $team->id)
                ->whereHas('stage', fn ($stage) => $stage->where('category', 'waiting'))
                ->where('stage_changed_at', '<=', now()->subDays($team->auto_close_days))
                ->get()
                ->each(function (Ticket $ticket) use ($tickets, $team, $done, &$closed): void {
                    $tickets->event($ticket, null, "Chiuso in automatico: nessuna risposta del cliente da {$team->auto_close_days} giorni.");
                    $tickets->update($ticket, ['stage_id' => $done->id]);
                    $closed++;
                });
        }

        $this->info("Ticket chiusi: {$closed}.");

        return self::SUCCESS;
    }
}
