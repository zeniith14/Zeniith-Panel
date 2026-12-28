<?php

namespace App\Services;

use App\Models\Customer;
use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\NetworkAccessServer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Contatori mostrati accanto alle voci del secondo pannello di navigazione.
 * Sono calcolati per utente (gli ordini di lavoro seguono la sua visibilità)
 * e tenuti in cache pochi secondi: il menu è su ogni pagina, non deve pesare.
 * Ticket Zammad: solo dalla copia locale già presente, mai una chiamata di
 * rete per disegnare il menu.
 */
class NavigationCounts
{
    private const TTL_SECONDS = 30;

    public function __construct(
        private readonly WorkOrderListService $workOrders,
        private readonly ZammadTicketCache $zammadCache,
    ) {}

    /**
     * @return array{
     *     workOrders: array{total: int, scheduled: int, in_progress: int, overdue: int, urgent: int, completed: int},
     *     clients: int,
     *     infra: array<string, int>,
     *     tickets: array{total: int, states: array<int, array{name: string, count: int}>}|null
     * }
     */
    public function for(User $user): array
    {
        return Cache::remember('nav.counts.'.$user->id, now()->addSeconds(self::TTL_SECONDS), fn (): array => [
            'workOrders' => $this->safely(fn (): array => $this->workOrders->kpis($user, []), [
                'total' => 0, 'scheduled' => 0, 'in_progress' => 0, 'overdue' => 0, 'urgent' => 0, 'completed' => 0,
            ]),
            'clients' => $this->safely(fn (): int => Customer::query()->count(), 0),
            'infra' => $this->safely(fn (): array => class_exists(InfrastructureNode::class) ? [
                'nodes' => InfrastructureNode::query()->count(),
                'pops' => InfrastructurePop::query()->count(),
                'racks' => InfrastructureRack::query()->count(),
                'uplinks' => InfrastructureUplink::query()->count(),
                'links' => InfrastructureLink::query()->count(),
                'bras' => NetworkAccessServer::query()->count(),
                'ip_blocks' => IpBlock::query()->count(),
            ] : [], []),
            'tickets' => $this->tickets(),
        ]);
    }

    /**
     * @return array{total: int, states: array<int, array{name: string, count: int}>}|null
     */
    private function tickets(): ?array
    {
        $tickets = $this->zammadCache->peekTickets();
        $metadata = $this->zammadCache->peekMetadata();

        if ($tickets === null) {
            return null;
        }

        $countByState = collect($tickets)->countBy(fn (array $ticket): int => (int) ($ticket['state_id'] ?? 0));
        $states = collect($metadata['states'] ?? [])
            ->mapWithKeys(fn (array $state): array => [(int) $state['id'] => [
                'name' => ucfirst((string) $state['name']),
                'count' => (int) ($countByState[(int) $state['id']] ?? 0),
            ]])
            ->all();

        return ['total' => count($tickets), 'states' => $states];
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
