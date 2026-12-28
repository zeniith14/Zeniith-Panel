<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Visibilità a cascata degli ordini di lavoro: root vede tutto; gli altri
 * vedono il proprio lavoro (assegnato da loro o a loro) più quello di chi ha
 * un'azione di rango inferiore; chi può assegnare vede anche il pool non
 * ancora assegnato. Condivisa da elenco, dettaglio e attività dell'ordine.
 */
class WorkOrderVisibilityService
{
    /**
     * @return Builder<WorkOrder>
     */
    public function queryFor(User $user): Builder
    {
        $query = WorkOrder::query();

        if ($user->isRoot()) {
            return $query;
        }

        $canAssign = $user->can('work_orders.assign');
        $teamIds = [$user->id, ...$this->subordinateIdsFor($user)];

        return $query->where(function (Builder $scope) use ($teamIds, $canAssign): void {
            $scope->orWhereIn('assigned_by_id', $teamIds)
                ->orWhereIn('technician_id', $teamIds);

            if ($canAssign) {
                $scope->orWhereNull('assigned_by_id');
            }
        });
    }

    public function canSee(User $user, WorkOrder $workOrder): bool
    {
        return $this->queryFor($user)->whereKey($workOrder->id)->exists();
    }

    /**
     * @return array<int, int>
     */
    private function subordinateIdsFor(User $user): array
    {
        $myRank = $user->highestRolePosition();

        if ($myRank === null) {
            return [];
        }

        return User::query()
            ->where('id', '!=', $user->id)
            ->where('role', '!=', 'root')
            ->with('roles')
            ->get()
            ->filter(fn (User $candidate) => ($candidate->highestRolePosition() ?? 0) < $myRank)
            ->pluck('id')
            ->all();
    }
}
