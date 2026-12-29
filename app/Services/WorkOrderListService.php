<?php

namespace App\Services;

use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\LocalDate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Elenco e KPI degli ordini di lavoro calcolati sul database, sempre dentro il perimetro
 * di visibilità dell'utente: né i filtri né i conteggi possono mostrare ordini che non vede.
 *
 * I KPI rispettano i filtri "di perimetro" (testo, tecnico, cliente, date) ma non quelli
 * che i KPI stessi rappresentano (stato, priorità, ritardo): così le schede fanno da filtro.
 */
class WorkOrderListService
{
    private const OPEN = ['scheduled', 'in_progress'];

    private const PRIORITY_RANK = "CASE work_orders.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 WHEN 'low' THEN 3 ELSE 4 END";

    private const STATUS_RANK = "CASE work_orders.status WHEN 'in_progress' THEN 0 WHEN 'scheduled' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END";

    public function __construct(private readonly WorkOrderVisibilityService $visibility) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<WorkOrder>
     */
    public function query(User $user, array $filters): Builder
    {
        $query = $this->scoped($user, $filters);

        if (! empty($filters['status'])) {
            $query->where('work_orders.status', $filters['status']);
        }
        if (! empty($filters['priority'])) {
            $query->where('work_orders.priority', $filters['priority']);
        }
        if (! empty($filters['overdue'])) {
            $query->whereIn('work_orders.status', self::OPEN)->where('work_orders.scheduled_end', '<', LocalDate::wallClock());
        }

        $this->sort($query, $filters['sort'] ?? null, $filters['dir'] ?? 'asc');

        return $query
            ->with(['site.customer', 'site.assignments', 'interventionReport', 'technician'])
            ->withSum(['timeEntries as worked_seconds' => fn ($q) => $q->whereNotNull('ended_at')], 'seconds');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: int, scheduled: int, in_progress: int, overdue: int, urgent: int, completed: int}
     */
    public function kpis(User $user, array $filters): array
    {
        $row = $this->scoped($user, $filters)->toBase()->selectRaw(
            "count(*) as total,
            coalesce(sum(case when work_orders.status = 'scheduled' then 1 else 0 end), 0) as scheduled,
            coalesce(sum(case when work_orders.status = 'in_progress' then 1 else 0 end), 0) as in_progress,
            coalesce(sum(case when work_orders.status in ('scheduled', 'in_progress') and work_orders.scheduled_end < ? then 1 else 0 end), 0) as overdue,
            coalesce(sum(case when work_orders.status in ('scheduled', 'in_progress') and work_orders.priority = 'urgent' then 1 else 0 end), 0) as urgent,
            coalesce(sum(case when work_orders.status = 'completed' then 1 else 0 end), 0) as completed",
            [LocalDate::wallClock()],
        )->first();

        return array_map('intval', (array) $row);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<WorkOrder>
     */
    private function scoped(User $user, array $filters): Builder
    {
        $query = $this->visibility->queryFor($user);

        if (! empty($filters['q'])) {
            $like = '%'.addcslashes((string) $filters['q'], '%_\\').'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('work_orders.title', 'like', $like)
                    ->orWhere('work_orders.code', 'like', $like)
                    ->orWhere('work_orders.technician_name', 'like', $like)
                    ->orWhereHas('site', fn (Builder $s) => $s->where('name', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)))
                    ->orWhereHas('technician', fn (Builder $t) => $t->where('name', 'like', $like));
            });
        }
        if (! empty($filters['technician_id'])) {
            $query->where('work_orders.technician_id', (int) $filters['technician_id']);
        }
        if (! empty($filters['customer_id'])) {
            $query->whereHas('site', fn (Builder $s) => $s->where('customer_id', (int) $filters['customer_id']));
        }
        if (! empty($filters['from'])) {
            $query->whereDate('work_orders.scheduled_start', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('work_orders.scheduled_start', '<=', $filters['to']);
        }

        return $query;
    }

    /**
     * @param  Builder<WorkOrder>  $query
     */
    private function sort(Builder $query, ?string $sort, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'code' => $query->orderBy('work_orders.code', $direction),
            'title' => $query->orderBy('work_orders.title', $direction),
            'status' => $query->orderByRaw(self::STATUS_RANK.' '.$direction),
            'priority' => $query->orderByRaw(self::PRIORITY_RANK.' '.$direction),
            'scheduled_start' => $query->orderBy('work_orders.scheduled_start', $direction),
            'customer' => $query->orderBy(
                CustomerSite::query()->join('customers', 'customers.id', '=', 'customer_sites.customer_id')
                    ->whereColumn('customer_sites.id', 'work_orders.customer_site_id')->select('customers.name'),
                $direction,
            ),
            'technician' => $query->orderByRaw('COALESCE((select users.name from users where users.id = work_orders.technician_id), work_orders.technician_name) '.$direction),
            // Predefinito: priorità (urgenti prima) e poi ordine cronologico.
            default => $query->orderByRaw(self::PRIORITY_RANK)->orderBy('work_orders.scheduled_start'),
        };

        $query->orderByDesc('work_orders.id');
    }
}
