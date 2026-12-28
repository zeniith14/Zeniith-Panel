<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * Chi deve ricevere un alert nel gestionale: sempre i root (bypassano ogni
 * permesso, vedi Gate::before in AppServiceProvider), più chiunque abbia
 * l'"azione" (ruolo spatie/laravel-permission) collegata al permesso
 * indicato - stessa logica di visibilità già usata dalle rotte web (es.
 * 'permission:clients.view' su clients.machines.reports.show), non un
 * elenco di destinatari separato da tenere sincronizzato a mano.
 */
class AlertRecipients
{
    /**
     * @return Collection<int, User>
     */
    public static function forPermission(string $permission): Collection
    {
        $permissionModel = Permission::query()->where('name', $permission)->first();
        $roleNames = $permissionModel?->roles()->pluck('name') ?? collect();

        return User::query()
            ->where('role', 'root')
            ->when(
                $roleNames->isNotEmpty(),
                fn ($query) => $query->orWhereHas('roles', fn ($r) => $r->whereIn('name', $roleNames)),
            )
            ->get();
    }
}
