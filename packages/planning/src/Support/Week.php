<?php

namespace Modules\Planning\Support;

use App\Contracts\AgendaSource;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Planning\Models\Shift;

/** La settimana di un gruppo di persone: turni assegnati e impegni. */
final class Week
{
    /**
     * @param  list<int>  $userIds
     * @return array{shifts: Collection<int, Shift>, entries: Collection<int, array{user_id: int, starts_at: CarbonInterface, ends_at: CarbonInterface, label: string, url: string|null}>}
     */
    public function load(array $userIds, Carbon $monday): array
    {
        $end = $monday->copy()->addWeek();

        $orders = WorkOrder::query()->whereIn('technician_id', $userIds)->where('status', '!=', 'cancelled')
            ->where('scheduled_start', '<', $end)->where('scheduled_end', '>', $monday)->get()
            ->map(fn (WorkOrder $order): array => [
                'user_id' => (int) $order->technician_id,
                'starts_at' => $order->scheduled_start,
                'ends_at' => $order->scheduled_end,
                'label' => "{$order->code} {$order->title}",
                'url' => route('work-orders.show', $order),
            ]);

        $others = collect(app()->tagged(AgendaSource::class))
            ->flatMap(fn (AgendaSource $source): array => $source->entries($userIds, $monday, $end));

        return [
            'shifts' => Shift::query()->whereIn('user_id', $userIds)->where('starts_at', '>=', $monday)->where('starts_at', '<', $end)->orderBy('starts_at')->get(),
            'entries' => $orders->concat($others)->sortBy('starts_at')->values(),
        ];
    }

    /**
     * Chi ha un turno che copre tutto l'orario chiesto e nessun impegno sopra.
     *
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    public function free(Collection $users, Carbon $start, Carbon $end): Collection
    {
        $week = $this->load($users->pluck('id')->all(), $start->copy()->startOfWeek());

        return $users->filter(fn (User $user): bool => $week['shifts']->contains(fn (Shift $shift): bool => $shift->user_id === $user->id && $shift->starts_at->lte($start) && $shift->ends_at->gte($end))
            && ! $week['entries']->contains(fn (array $entry): bool => $entry['user_id'] === $user->id && $entry['starts_at']->lt($end) && $entry['ends_at']->gt($start)))
            ->values();
    }

    /**
     * Copia i turni della settimana precedente, saltando chi ne ha già in quell'orario.
     *
     * @param  list<int>  $userIds
     */
    public function copyPrevious(array $userIds, Carbon $monday): int
    {
        return DB::transaction(function () use ($userIds, $monday): int {
            $copied = 0;
            $previous = Shift::query()->whereIn('user_id', $userIds)
                ->where('starts_at', '>=', $monday->copy()->subWeek())->where('starts_at', '<', $monday)->get();

            foreach ($previous as $shift) {
                $start = $shift->starts_at->addWeek();
                $end = $shift->ends_at->addWeek();

                if (! $this->overlaps($shift->user_id, $start, $end)) {
                    Shift::query()->create(['user_id' => $shift->user_id, 'starts_at' => $start, 'ends_at' => $end, 'note' => $shift->note]);
                    $copied++;
                }
            }

            return $copied;
        });
    }

    public function overlaps(int $userId, CarbonInterface $start, CarbonInterface $end): bool
    {
        return Shift::query()->where('user_id', $userId)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
    }
}
