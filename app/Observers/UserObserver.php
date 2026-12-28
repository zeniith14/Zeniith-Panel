<?php

namespace App\Observers;

use App\Models\User;
use App\Services\ZammadWorkOrderSync;

/** Un utente appena creato prende gli ordini che Zammad aveva assegnato a lui. */
class UserObserver
{
    public function created(User $user): void
    {
        app(ZammadWorkOrderSync::class)->assignPendingOwner($user);
    }
}
