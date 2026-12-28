<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use App\Models\WorkOrder;
use Illuminate\View\View;

class NetworkStatusController extends Controller
{
    public function index(): View
    {
        $serviceStatusCounts = SiteAssignment::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $siteStatusCounts = CustomerSite::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $recentServices = SiteAssignment::query()
            ->with('site.customer')
            ->latest('updated_at')
            ->limit(8)
            ->get();

        return view('isp-network::network-status.index', [
            'activeSites' => (int) ($siteStatusCounts['active'] ?? 0),
            'provisioningSites' => collect(['pending', 'validating', 'provisioning'])
                ->sum(fn (string $status): int => (int) ($siteStatusCounts[$status] ?? 0)),
            'serviceAlerts' => collect(['suspended', 'error'])
                ->sum(fn (string $status): int => (int) ($serviceStatusCounts[$status] ?? 0)),
            'openWorkOrders' => WorkOrder::query()
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->count(),
            'serviceStatusCounts' => $serviceStatusCounts,
            'recentServices' => $recentServices,
        ]);
    }
}
