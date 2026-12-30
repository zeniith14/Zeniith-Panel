<?php

namespace App\Support\Visibility;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Quali record vede un utente, in base a chi ne è responsabile. Ogni modulo
 * dichiara tre permessi: "{modulo}.view" (solo i propri), "{modulo}.view_team"
 * (anche quelli delle proprie squadre) e "{modulo}.view_all" (tutti).
 * I record senza responsabile li vede chi ha almeno la squadra.
 */
final class RecordVisibility
{
    /**
     * @return list<int>|null null = nessun limite
     */
    public function userIds(User $user, string $module): ?array
    {
        if ($user->can("{$module}.view_all")) {
            return null;
        }

        if (! $user->can("{$module}.view_team")) {
            return [$user->id];
        }

        $teammates = Team::query()
            ->where('leader_id', $user->id)
            ->orWhereHas('members', fn (Builder $query) => $query->whereKey($user->id))
            ->with('members:id')
            ->get()
            ->flatMap(fn (Team $team): array => [...$team->members->modelKeys(), $team->leader_id]);

        return $teammates->push($user->id)->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public function scope(Builder $query, User $user, string $module, string $ownerColumn = 'owner_id'): Builder
    {
        $ids = $this->userIds($user, $module);

        if ($ids === null) {
            return $query;
        }

        $column = $query->qualifyColumn($ownerColumn);
        $withUnassigned = $user->can("{$module}.view_team");

        return $query->where(fn (Builder $inner) => $inner
            ->whereIn($column, $ids)
            ->when($withUnassigned, fn (Builder $q) => $q->orWhereNull($column)));
    }

    public function allows(User $user, string $module, ?int $ownerId): bool
    {
        $ids = $this->userIds($user, $module);

        if ($ids === null) {
            return true;
        }

        return $ownerId === null ? $user->can("{$module}.view_team") : in_array($ownerId, $ids, true);
    }
}
