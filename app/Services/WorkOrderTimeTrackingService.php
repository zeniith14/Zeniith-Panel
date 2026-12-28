<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkOrderTimeTrackingService
{
    public function __construct(private readonly WorkOrderAuditLog $audit) {}

    /**
     * Avvia il timer dell'utente sull'ordine. Un utente può avere un solo
     * timer attivo alla volta (su qualunque ordine); un ordine "pianificato"
     * passa automaticamente "in corso".
     */
    public function start(WorkOrder $workOrder, User $user): WorkOrderTimeEntry
    {
        return DB::transaction(function () use ($workOrder, $user): WorkOrderTimeEntry {
            $workOrder = WorkOrder::query()->lockForUpdate()->findOrFail($workOrder->id);

            if (! in_array($workOrder->status, ['scheduled', 'in_progress'], true)) {
                throw ValidationException::withMessages(['timer' => 'Non si può registrare tempo su un ordine completato o annullato.']);
            }

            $running = WorkOrderTimeEntry::query()->where('user_id', $user->id)->whereNull('ended_at')->lockForUpdate()->with('workOrder:id,code')->first();
            if ($running !== null) {
                throw ValidationException::withMessages(['timer' => "Hai già un timer attivo sull'ordine {$running->workOrder->code}."]);
            }

            if ($workOrder->status === 'scheduled') {
                $workOrder->update(['status' => 'in_progress']);
                $this->audit->record($workOrder, 'status_changed', ['from' => 'scheduled', 'to' => 'in_progress', 'reason' => 'timer'], $user);
            }

            $entry = WorkOrderTimeEntry::create([
                'work_order_id' => $workOrder->id,
                'user_id' => $user->id,
                'started_at' => now(),
                'source' => 'timer',
            ]);
            $this->audit->record($workOrder, 'timer_started', [], $user);

            return $entry;
        });
    }

    public function stop(WorkOrder $workOrder, User $user): WorkOrderTimeEntry
    {
        return DB::transaction(function () use ($workOrder, $user): WorkOrderTimeEntry {
            $entry = WorkOrderTimeEntry::query()
                ->where('work_order_id', $workOrder->id)->where('user_id', $user->id)->whereNull('ended_at')
                ->lockForUpdate()->first();

            if ($entry === null) {
                throw ValidationException::withMessages(['timer' => 'Non hai un timer attivo su questo ordine.']);
            }

            $entry->update([
                'ended_at' => now(),
                'seconds' => max(0, (int) $entry->started_at->diffInSeconds(now())),
            ]);
            $this->audit->record($workOrder, 'timer_stopped', ['minutes' => intdiv($entry->seconds, 60)], $user);

            return $entry;
        });
    }

    /** Consuntivazione a posteriori, in minuti. */
    public function logManual(WorkOrder $workOrder, User $user, int $minutes, ?string $note = null): WorkOrderTimeEntry
    {
        if ($minutes < 1 || $minutes > 1440) {
            throw ValidationException::withMessages(['minutes' => 'Indica tra 1 e 1440 minuti.']);
        }

        $entry = WorkOrderTimeEntry::create([
            'work_order_id' => $workOrder->id,
            'user_id' => $user->id,
            'started_at' => now()->subMinutes($minutes),
            'ended_at' => now(),
            'seconds' => $minutes * 60,
            'source' => 'manual',
            'note' => $note,
        ]);
        $this->audit->record($workOrder, 'time_logged', ['minutes' => $minutes, 'note' => $note], $user);

        return $entry;
    }
}
