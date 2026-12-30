<?php

namespace Modules\Calendar\Support;

use App\Contracts\AgendaSource;
use Carbon\CarbonInterface;
use Modules\Calendar\Models\Event;

/** Gli impegni del calendario, per chi pianifica le persone. */
final class EventAgenda implements AgendaSource
{
    public function entries(array $userIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $events = Event::query()->with('guests:id')->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)
            ->where(fn ($query) => $query->whereIn('owner_id', $userIds)->orWhereHas('guests', fn ($guests) => $guests->whereIn('users.id', $userIds)))
            ->orderBy('starts_at')->get();
        $entries = [];
        foreach ($events as $event) {
            foreach (array_intersect([$event->owner_id, ...$event->guests->pluck('id')->all()], $userIds) as $userId) {
                $entries[] = ['user_id' => (int) $userId, 'starts_at' => $event->starts_at, 'ends_at' => $event->ends_at,
                    'label' => $event->is_private ? 'Impegno privato' : $event->title, 'url' => null];
            }
        }

        return $entries;
    }
}
