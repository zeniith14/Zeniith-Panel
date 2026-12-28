<?php

namespace App\Jobs;

use App\Services\ZammadWorkOrderSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Legge un ticket Zammad e crea o aggiorna il suo ordine di lavoro. */
class SyncWorkOrderFromZammadJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $ticketId) {}

    public function handle(ZammadWorkOrderSync $sync): void
    {
        $sync->pullTicketId($this->ticketId);
    }
}
