<?php

namespace Modules\Appointments\Support;

use App\Contracts\AgendaSource;
use Carbon\CarbonInterface;
use Modules\Appointments\Models\Appointment;

final class AppointmentAgenda implements AgendaSource
{
    public function entries(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        return Appointment::query()->with('type:id,name')->where('status', 'confirmed')->whereIn('user_id', $userIds)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get()
            ->map(fn (Appointment $appointment): array => [
                'user_id' => (int) $appointment->user_id,
                'starts_at' => $appointment->starts_at,
                'ends_at' => $appointment->ends_at,
                'label' => "{$appointment->type->name}: {$appointment->contact_name}",
                'url' => null,
            ])->all();
    }
}
