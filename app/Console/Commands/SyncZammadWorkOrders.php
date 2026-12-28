<?php

namespace App\Console\Commands;

use App\Services\ZammadApiService;
use App\Services\ZammadWorkOrderSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('zammad:sync-work-orders')]
#[Description('Allinea gli ordini di lavoro agli ultimi ticket Zammad modificati')]
class SyncZammadWorkOrders extends Command
{
    public function handle(ZammadApiService $zammad, ZammadWorkOrderSync $sync): int
    {
        if (! $zammad->isConfigured()) {
            $this->warn('Zammad non configurato.');

            return self::SUCCESS;
        }

        $tickets = $zammad->recentTicketsExpanded();
        if ($tickets === null) {
            $this->error('Zammad non raggiungibile.');

            return self::FAILURE;
        }

        foreach ($tickets as $ticket) {
            $sync->pullTicket($ticket);
        }

        $this->info(count($tickets).' ticket sincronizzati.');

        return self::SUCCESS;
    }
}
