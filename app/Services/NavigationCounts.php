<?php

namespace App\Services;

use App\Contracts\NetworkOverview;
use App\Contracts\TicketDesk;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Contatori mostrati accanto alle voci del secondo pannello di navigazione.
 * Sono calcolati per utente (gli ordini di lavoro seguono la sua visibilità)
 * e tenuti in cache pochi secondi: il menu è su ogni pagina, non deve pesare.
 */
class NavigationCounts
{
    private const TTL_SECONDS = 30;

    public function __construct(private readonly WorkOrderListService $workOrders) {}

    /**
     * @return array{
     *     workOrders: array{total: int, scheduled: int, in_progress: int, overdue: int, urgent: int, completed: int},
     *     clients: int,
     *     infra: array<string, int>,
     *     tickets: array{open: int, mine: int, unassigned: int, late: int}|null
     * }
     */
    public function for(User $user): array
    {
        return Cache::remember('nav.counts.'.$user->id, now()->addSeconds(self::TTL_SECONDS), fn (): array => [
            'workOrders' => $this->safely(fn (): array => $this->workOrders->kpis($user, []), [
                'total' => 0, 'scheduled' => 0, 'in_progress' => 0, 'overdue' => 0, 'urgent' => 0, 'completed' => 0,
            ]),
            'clients' => $this->safely(fn (): int => Customer::query()->count(), 0),
            'infra' => $this->safely(fn (): array => app()->bound(NetworkOverview::class) ? app(NetworkOverview::class)->counts() : [], []),
            'tickets' => $this->safely(fn (): ?array => app()->bound(TicketDesk::class) ? app(TicketDesk::class)->counts($user) : null, null),
        ]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private function safely(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
