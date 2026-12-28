<?php

namespace Modules\DaneaSync\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\View\View;
use Modules\DaneaSync\Models\DaneaSyncRun;
use Modules\DaneaSync\Support\DaneaLink;

class DaneaController extends Controller
{
    public function index(): View
    {
        $lastSync = DaneaSyncRun::query()->latest('completed_at')->first();
        $syncedCustomersCount = DaneaLink::query(Customer::class)
            ->whereNotNull('synced_at')
            ->whereNull('removed_at')
            ->count();
        $connectivityCustomersCount = DaneaLink::query(Customer::class)
            ->whereNotNull('synced_at')
            ->whereNull('removed_at')
            ->where('data->connectivity', true)
            ->count();

        return view('danea-sync::danea.index', [
            'lastSync' => $lastSync,
            'syncedCustomersCount' => $syncedCustomersCount,
            'connectivityCustomersCount' => $connectivityCustomersCount,
        ]);
    }
}
