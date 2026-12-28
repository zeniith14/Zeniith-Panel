<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use Illuminate\Support\Facades\Auth;

/**
 * Registro storico delle azioni su un ordine di lavoro: chi, cosa, quando e i valori
 * prima/dopo. Solo aggiunte: le righe non si modificano né si cancellano.
 */
class WorkOrderAuditLog
{
    /** Campi dell'ordine di cui si tiene traccia nelle modifiche. */
    private const TRACKED = ['title', 'description', 'status', 'zammad_state', 'priority', 'technician_id', 'scheduled_start', 'scheduled_end', 'customer_site_id'];

    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(WorkOrder $workOrder, string $action, array $meta = [], ?User $user = null): WorkOrderLog
    {
        return WorkOrderLog::query()->create([
            'work_order_id' => $workOrder->id,
            'user_id' => ($user ?? Auth::user())?->id,
            'action' => $action,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    /**
     * Registra una modifica con i soli campi cambiati (prima → dopo).
     *
     * @param  array<string, mixed>  $before  Valori prima dell'update (WorkOrder::only(TRACKED)).
     */
    public function recordChanges(WorkOrder $workOrder, array $before, ?User $user = null): void
    {
        $changes = [];
        foreach (self::TRACKED as $field) {
            $old = $this->normalize($before[$field] ?? null);
            $new = $this->normalize($workOrder->{$field});
            if ($old !== $new) {
                $changes[$field] = ['from' => $old, 'to' => $new];
            }
        }
        if ($changes === []) {
            return;
        }

        if (in_array(array_keys($changes), [['status'], ['status', 'zammad_state']], true)) {
            $this->record($workOrder, 'status_changed', $changes['status'], $user);

            return;
        }
        $this->record($workOrder, 'updated', ['changes' => $changes], $user);
    }

    /**
     * @return list<string>
     */
    public static function trackedFields(): array
    {
        return self::TRACKED;
    }

    private function normalize(mixed $value): mixed
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i') : $value;
    }
}
