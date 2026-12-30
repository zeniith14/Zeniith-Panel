<?php

namespace Modules\Appointments\Support;

use App\Contracts\AgendaSource;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\LocalDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Models\AppointmentType;

/**
 * Orari liberi e prenotazioni. Una persona è occupata se ha un appuntamento
 * confermato o un ordine di lavoro in quell'intervallo.
 */
final class Calendar
{
    /**
     * Orari in cui almeno una persona del tipo è libera.
     *
     * @return list<string> "H:i"
     */
    public function freeSlots(AppointmentType $type, Carbon $day, ?int $ignoreId = null): array
    {
        $today = LocalDate::today();
        $day = $day->copy()->startOfDay();

        if (! $type->is_active || $day->lt($today) || $day->gt($today->copy()->addDays($type->max_days_ahead))
            || ! in_array($day->dayOfWeekIso, $type->working_days, true)) {
            return [];
        }

        $staff = $type->staff()->pluck('users.id')->all();
        $busy = $this->busy($staff, $day, $day->copy()->addDay(), $ignoreId);
        $earliest = LocalDate::wallClock()->addHours($type->min_notice_hours);
        $end = $day->copy()->setTimeFromTimeString($type->work_end);
        $slots = [];

        for ($start = $day->copy()->setTimeFromTimeString($type->work_start); $start->copy()->addMinutes($type->duration_minutes)->lte($end); $start->addMinutes($type->duration_minutes)) {
            if ($start->gte($earliest) && $this->firstFree($staff, $busy, $start, $start->copy()->addMinutes($type->duration_minutes)) !== null) {
                $slots[] = $start->format('H:i');
            }
        }

        return $slots;
    }

    /**
     * Prenotazione dal pubblico: l'orario deve essere tra quelli proposti.
     *
     * @param  array<string, mixed>  $contact
     */
    public function book(AppointmentType $type, Carbon $start, array $contact): Appointment
    {
        return DB::transaction(function () use ($type, $start, $contact): Appointment {
            // Il blocco sulle persone mette in fila chi prenota nello stesso momento,
            // anche con tipi diversi. Va preso prima di ogni altra lettura.
            $staff = $type->staff()->lockForUpdate()->pluck('users.id')->all();

            if (! in_array($start->format('H:i'), $this->freeSlots($type, $start), true)) {
                throw new InvalidArgumentException('Questo orario non è più libero. Scegline un altro.');
            }

            $end = $start->copy()->addMinutes($type->duration_minutes);
            $userId = $this->firstFree($staff, $this->busy($staff, $start, $end), $start, $end);

            return $type->appointments()->create([...$contact, 'user_id' => $userId, 'starts_at' => $start, 'ends_at' => $end]);
        }, 3);
    }

    /**
     * Fissato dal pannello: anche fuori orario, ma senza doppie prenotazioni.
     *
     * @param  array<string, mixed>  $data
     */
    public function schedule(AppointmentType $type, Carbon $start, int $userId, array $data): Appointment
    {
        return DB::transaction(function () use ($type, $start, $userId, $data): Appointment {
            User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $end = $start->copy()->addMinutes($type->duration_minutes);

            if ($this->firstFree([$userId], $this->busy([$userId], $start, $end), $start, $end) === null) {
                throw new InvalidArgumentException('In quell’orario la persona è già occupata.');
            }

            return $type->appointments()->create([...$data, 'user_id' => $userId, 'starts_at' => $start, 'ends_at' => $end]);
        }, 3);
    }

    /**
     * Sposta un appuntamento confermato. Dal pubblico vale solo un orario tra
     * quelli proposti (e può cambiare la persona); dal pannello resta la stessa.
     */
    public function reschedule(Appointment $appointment, Carbon $start, bool $fromPublic): void
    {
        DB::transaction(function () use ($appointment, $start, $fromPublic): void {
            $type = $appointment->type;
            $staff = $fromPublic ? $type->staff()->lockForUpdate()->pluck('users.id')->all() : [$appointment->user_id];
            if (! $fromPublic) {
                User::query()->whereKey($staff)->lockForUpdate()->get();
            }
            $current = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($current->status !== 'confirmed') {
                throw new InvalidArgumentException('Un appuntamento annullato non si sposta.');
            }
            if ($fromPublic && ! in_array($start->format('H:i'), $this->freeSlots($type, $start, $current->id), true)) {
                throw new InvalidArgumentException('Questo orario non è più libero. Scegline un altro.');
            }

            $end = $start->copy()->addMinutes($type->duration_minutes);
            $busy = $this->busy($staff, $start, $end, $current->id);
            // Se la persona di prima è libera resta la sua.
            $userId = $this->firstFree([$current->user_id], $busy, $start, $end) ?? $this->firstFree($staff, $busy, $start, $end);

            if ($userId === null) {
                throw new InvalidArgumentException('In quell’orario la persona è già occupata.');
            }

            $appointment->update(['user_id' => $userId, 'starts_at' => $start, 'ends_at' => $end, 'reminder_sent_at' => null]);
        }, 3);
    }

    /**
     * @param  list<int>  $users
     * @return Collection<int, array{user: int, start: Carbon|CarbonInterface, end: Carbon|CarbonInterface}>
     */
    private function busy(array $users, Carbon $from, Carbon $to, ?int $ignoreId = null): Collection
    {
        $appointments = Appointment::query()->where('status', 'confirmed')->whereIn('user_id', $users)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get()
            ->map(fn (Appointment $a): array => ['user' => (int) $a->user_id, 'start' => $a->starts_at, 'end' => $a->ends_at]);

        $orders = WorkOrder::query()->whereIn('technician_id', $users)->whereNotIn('status', ['cancelled', 'completed'])
            ->where('scheduled_start', '<', $to)->where('scheduled_end', '>', $from)->get()
            ->map(fn (WorkOrder $o): array => ['user' => (int) $o->technician_id, 'start' => $o->scheduled_start, 'end' => $o->scheduled_end]);

        // Chi è in ferie non si può prenotare, qualunque modulo lo dica.
        $absences = collect(app()->tagged(AgendaSource::class))
            ->flatMap(fn (AgendaSource $source): array => $source->entries($users, $from->copy()->startOfDay(), $to->copy()->endOfDay()))
            ->filter(fn (array $entry): bool => $entry['absence'] ?? false)
            ->map(fn (array $entry): array => ['user' => $entry['user_id'], 'start' => $entry['starts_at'], 'end' => $entry['ends_at']]);

        return $appointments->concat($orders)->concat($absences)->values();
    }

    /** @param  list<int>  $users */
    private function firstFree(array $users, Collection $busy, Carbon $start, Carbon $end): ?int
    {
        // A chi ha meno impegni nel periodo, così il carico si divide.
        $load = $busy->countBy('user');

        return collect($users)
            ->reject(fn (int $id): bool => $busy->contains(fn (array $slot): bool => $slot['user'] === $id && $slot['start'] < $end && $slot['end'] > $start))
            ->sortBy(fn (int $id): int => $load->get($id, 0))
            ->first();
    }
}
