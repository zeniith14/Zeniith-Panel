<?php

namespace App\Observers;

use App\Jobs\CreateZammadTicketForWorkOrderJob;
use App\Jobs\PushWorkOrderToZammadJob;
use App\Models\WorkOrder;
use App\Support\Zammad\WorkOrderStates;

/**
 * Tiene coerenti lo stato dell'ordine e quello del ticket Zammad e, quando
 * la modifica nasce nel gestionale, la manda a Zammad.
 */
class WorkOrderObserver
{
    public function created(WorkOrder $workOrder): void
    {
        if ($workOrder->skipZammadPush || $workOrder->zammad_ticket_id || $workOrder->customer_site_id === null) {
            return;
        }

        CreateZammadTicketForWorkOrderJob::dispatch($workOrder->id);
    }

    public function updating(WorkOrder $workOrder): void
    {
        if ($workOrder->skipZammadPush) {
            return;
        }

        if ($workOrder->isDirty('zammad_state') && ! $workOrder->isDirty('status')) {
            $workOrder->status = WorkOrderStates::statusFor($workOrder->zammad_state);
        } elseif ($workOrder->isDirty('status') && ! $workOrder->isDirty('zammad_state')) {
            $workOrder->zammad_state = WorkOrderStates::zammadStateFor($workOrder->status);
        }
    }

    public function updated(WorkOrder $workOrder): void
    {
        if ($workOrder->skipZammadPush || ! $workOrder->zammad_ticket_id) {
            return;
        }

        if ($workOrder->wasChanged(['status', 'zammad_state', 'technician_id'])) {
            PushWorkOrderToZammadJob::dispatch($workOrder->id);
        }
    }
}
