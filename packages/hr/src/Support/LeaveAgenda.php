<?php

namespace Modules\Hr\Support;

use App\Contracts\AgendaSource;
use Carbon\CarbonInterface;
use Modules\Hr\Models\LeaveRequest;

/** Ferie e permessi approvati nell'agenda di chi pianifica e di chi prenota. */
final class LeaveAgenda implements AgendaSource
{
    public function entries(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $entries = [];
        $requests = LeaveRequest::query()->where('status', 'approved')
            ->whereHas('employee', fn ($query) => $query->whereIn('user_id', $userIds))
            ->whereDate('start_date', '<', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())
            ->with(['employee:id,user_id', 'leaveType:id,name,unit'])->get();

        foreach ($requests as $request) {
            $hourly = $request->leaveType->unit === 'hours';
            $label = $request->leaveType->name.($hourly ? ' ('.(float) $request->quantity.' ore)' : '');
            $last = $request->end_date->toDateString();

            for ($day = $request->start_date->copy(); $day->toDateString() <= $last; $day = $day->addDay()) {
                if ($day->toDateString() < $from->toDateString() || $day->toDateString() >= $to->toDateString()) {
                    continue;
                }
                $entries[] = [
                    'user_id' => (int) $request->employee->user_id,
                    'starts_at' => $day->copy()->startOfDay(),
                    'ends_at' => $day->copy()->endOfDay(),
                    'label' => $label,
                    'url' => null,
                    // Un'assenza di giornata intera occupa la persona; dei permessi a ore non sappiamo l'orario.
                    'absence' => ! $hourly,
                    'all_day' => true,
                ];
            }
        }

        return $entries;
    }
}
