<?php

namespace Modules\Projects\Support;

use Modules\Projects\Models\Task;

/** Chiusa un'attività ricorrente, nasce la successiva. */
final class TaskRecurrence
{
    public static function spawn(Task $done): ?Task
    {
        if ($done->repeat_unit === null || $done->end_date === null) {
            return null;
        }

        $interval = max(1, (int) $done->repeat_interval);
        $shift = fn ($date) => match ($done->repeat_unit) {
            'day' => $date->addDays($interval),
            'week' => $date->addWeeks($interval),
            'month' => $date->addMonthsNoOverflow($interval),
            default => $date->addYearsNoOverflow($interval),
        };
        $end = $shift($done->end_date);
        $next = null;

        if ($done->repeat_until === null || $end->lte($done->repeat_until)) {
            $next = $done->replicate(['status', 'progress']);
            $next->fill([
                'status' => 'todo',
                'progress' => 0,
                'start_date' => $done->start_date === null ? null : $shift($done->start_date),
                'end_date' => $end,
            ])->save();
        }

        // La ripetizione passa alla nuova: riaprire e richiudere la vecchia non ne crea un'altra.
        $done->forceFill(['repeat_unit' => null, 'repeat_interval' => null, 'repeat_until' => null])->save();

        return $next;
    }
}
