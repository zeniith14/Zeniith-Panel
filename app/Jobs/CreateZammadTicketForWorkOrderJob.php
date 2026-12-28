<?php

namespace App\Jobs;

use App\Models\WorkOrder;
use App\Services\ZammadWorkOrderSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Apre su Zammad, in background, il ticket di un ordine di lavoro creato nel gestionale. */
class CreateZammadTicketForWorkOrderJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $workOrderId) {}

    public function handle(ZammadWorkOrderSync $sync): void
    {
        $workOrder = WorkOrder::query()->with('site.customer', 'technician')->find($this->workOrderId);

        if ($workOrder !== null) {
            $sync->createTicket($workOrder);
        }
    }
}
