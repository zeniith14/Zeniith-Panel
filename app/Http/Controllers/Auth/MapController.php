<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\CustomerSite;
use App\Services\MapPointsService;
use Illuminate\View\View;

class MapController extends Controller
{
    public function map(MapPointsService $points): View
    {
        $sites = CustomerSite::query()
            ->select([
                'id',
                'customer_id',
                'name',
                'address',
                'city',
                'province',
                'postal_code',
                'country',
                'status',
                'lat',
                'lng',
                'position_source',
            ])
            ->with('customer:id,name,status,danea_code')
            ->orderBy('customer_id')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $mappedSites = $sites
            ->filter(fn (CustomerSite $site): bool => $site->lat !== null && $site->lng !== null)
            ->values();

        $centerLat = $mappedSites->isNotEmpty()
            ? round((float) $mappedSites->avg(fn (CustomerSite $site): float => (float) $site->lat), 6)
            : 40.851799;
        $centerLng = $mappedSites->isNotEmpty()
            ? round((float) $mappedSites->avg(fn (CustomerSite $site): float => (float) $site->lng), 6)
            : 14.268120;

        return view('customers.map', [
            'sites' => $sites,
            'layers' => $points->build($sites, auth()->user()),
            'mappedCount' => $mappedSites->count(),
            'mappedCustomerCount' => $mappedSites->pluck('customer_id')->unique()->count(),
            'unmappedCount' => $sites->count() - $mappedSites->count(),
            'centerLat' => $centerLat,
            'centerLng' => $centerLng,
            // "canManage" decide solo se mostrare il link alla diagnostica
            // di rete per ogni sede sulla mappa, non un permesso di "modifica
            // mappa" a sé stante.
            'canManage' => auth()->user()?->can('diagnostics.view') ?? false,
        ]);
    }
}
