<?php

namespace App\Jobs;

use App\Models\WorkOrder;
use App\Services\ZammadWorkOrderSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Riflette su Zammad, in background, lo stato e l'assegnazione di un ordine di lavoro. */
class PushWorkOrderToZammadJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $workOrderId) {}

    public function handle(ZammadWorkOrderSync $sync): void
    {
        $workOrder = WorkOrder::query()->with('technician')->find($this->workOrderId);

        if ($workOrder !== null) {
            $sync->push($workOrder);
        }
    }
}
