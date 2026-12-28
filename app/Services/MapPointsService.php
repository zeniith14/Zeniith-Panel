<?php

namespace App\Services;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\NetworkAccessServer;
use App\Models\SiteAssignment;
use App\Models\SystemAlert;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Plugins\PluginRepository;
use Illuminate\Support\Collection;

/**
 * Costruisce i punti della mappa per livello (clienti, POP/nodi, BRAS/NAS,
 * allarmi, ordini di lavoro in corso). Tutte le relazioni sono caricate in
 * blocco: il numero di query non dipende dal numero di sedi.
 */
class MapPointsService
{
    /** Priorità dello stato servizio mostrato in mappa (il migliore vince). */
    private const SERVICE_RANK = ['active' => 0, 'provisioning' => 1, 'validating' => 2, 'pending' => 3, 'suspended' => 4, 'error' => 5, 'released' => 6];

    public function __construct(private readonly PluginRepository $plugins) {}

    /**
     * @param  Collection<int, CustomerSite>  $sites
     * @return array<string, list<array<string, mixed>>>
     */
    public function build(Collection $sites, User $user): array
    {
        $hasIpAssignment = (new SiteAssignment)->isRelation('ipAssignment');
        $hasCustomerServicesRoute = \Illuminate\Support\Facades\Route::has('customer-services.index');

        $sites->loadMissing([
            'customer:id,name,danea_code,status',
            'assignments:id,customer_site_id,service_plan_id,ip_assignment_id,service_type,label,status',
            'assignments.servicePlan:id,name',
            ...($hasIpAssignment ? [
                'assignments.ipAssignment:id,ip_address_id,connection_type,pppoe_username,status',
                'assignments.ipAssignment.ipAddress:id,address',
            ] : []),
        ]);

        $alertsByCustomer = SystemAlert::query()->where('status', 'open')->whereIn('severity', ['warning', 'critical'])
            ->whereNotNull('customer_id')->latest('detected_at')->get(['customer_id', 'severity', 'title'])
            ->groupBy('customer_id');
        $activeWorkOrders = WorkOrder::query()->where('status', 'in_progress')->with('technician:id,name')->get()->groupBy('customer_site_id');

        $canOpenCustomer = $user->can('clients.view');
        $canCreateWorkOrder = $user->can('work_orders.assign');
        $canSeeWorkOrder = $user->can('work_orders.view');
        $canSeeAssets = $user->can('assets.view');
        $canSeeServices = $user->can('services.view');
        $canSeeDiagnostics = $user->can('diagnostics.view');

        $customerPoints = [];
        $alarmPoints = [];
        $workOrderPoints = [];

        foreach ($sites as $site) {
            if ($site->lat === null || $site->lng === null) {
                continue;
            }

            $service = $this->bestAssignment($site);
            $alerts = $alertsByCustomer->get($site->customer_id);
            $siteWorkOrders = $activeWorkOrders->get($site->id);
            $state = match (true) {
                $alerts !== null => 'alarm',
                $siteWorkOrders !== null => 'workorder',
                $service?->status === 'active' => 'active',
                default => 'inactive',
            };

            $base = [
                'id' => $site->id,
                'lat' => (float) $site->lat,
                'lng' => (float) $site->lng,
                'customer_name' => $site->customer?->name ?? 'Cliente',
                'customer_code' => $site->customer?->danea_code,
                'site_name' => $site->name ?: 'Sede',
                'address' => $site->fullAddress() ?? 'Indirizzo non disponibile',
                'client_url' => $canOpenCustomer && $site->customer ? route('clients.show', $site->customer) : null,
                'create_work_order_url' => $canCreateWorkOrder ? route('work-orders.index', ['site_id' => $site->id]) : null,
                'work_orders_url' => $canSeeWorkOrder ? route('work-orders.index') : null,
                'assets_url' => $canSeeAssets ? route('assets.index') : null,
                'services_url' => $canSeeServices && $site->customer && $hasCustomerServicesRoute ? route('customer-services.index', [$site->customer, $site]) : null,
                'diagnostics_url' => $canSeeDiagnostics && $site->customer ? route('diagnostics.show', $site->customer) : null,
                'position_source' => $site->position_source,
            ];

            $customerPoints[] = [
                ...$base,
                'customer_id' => (int) $site->customer_id,
                'state' => $state,
                'status' => $site->status ?? 'pending',
                'service_status' => $service?->status,
                'plan' => $service?->servicePlan?->name ?? $service?->label,
                'ip' => $hasIpAssignment ? ($service?->ipAssignment?->ipAddress?->address ?? $service?->ipAssignment?->pppoe_username) : null,
            ];

            if ($alerts !== null) {
                $alarmPoints[] = [...$base, 'severity' => $alerts->first()->severity, 'title' => $alerts->first()->title, 'count' => $alerts->count()];
            }

            foreach ($siteWorkOrders ?? [] as $workOrder) {
                $workOrderPoints[] = [
                    ...$base,
                    'code' => $workOrder->code,
                    'title' => $workOrder->title,
                    'technician' => $workOrder->technicianDisplayName(),
                    'work_order_url' => $canSeeWorkOrder ? route('work-orders.show', $workOrder) : null,
                ];
            }
        }

        return [
            'customers' => $customerPoints,
            'alarms' => $alarmPoints,
            'workorders' => $workOrderPoints,
            'pops' => $this->nodePoints(),
            'bras' => $this->brasPoints(),
        ];
    }

    private function bestAssignment(CustomerSite $site): ?SiteAssignment
    {
        return $site->assignments->sortBy(fn (SiteAssignment $assignment) => self::SERVICE_RANK[$assignment->status] ?? 9)->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function nodePoints(): array
    {
        if (! $this->plugins->isEnabled('panel/isp-network')) {
            return [];
        }

        return InfrastructurePop::query()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('nodes')->orderBy('name')->get()
            ->map(fn (InfrastructurePop $pop) => [
                'id' => $pop->id, 'lat' => (float) $pop->latitude, 'lng' => (float) $pop->longitude,
                'code' => $pop->slug, 'name' => $pop->name, 'status' => $pop->status, 'pops' => $pop->nodes_count,
                'address' => collect([$pop->address, $pop->city])->filter()->implode(', '),
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function brasPoints(): array
    {
        if (! $this->plugins->isEnabled('panel/isp-network')) {
            return [];
        }

        return NetworkAccessServer::query()->with(['pop:id,name,latitude,longitude', 'managementIps'])->get()
            ->filter(fn (NetworkAccessServer $nas) => $nas->pop?->latitude !== null && $nas->pop->longitude !== null)
            ->map(fn (NetworkAccessServer $nas) => [
                'id' => $nas->id, 'lat' => (float) $nas->pop->latitude, 'lng' => (float) $nas->pop->longitude,
                'name' => $nas->name, 'status' => $nas->status, 'pop' => $nas->pop->name,
                'management_ip' => $nas->managementIps->firstWhere('is_primary', true)?->management_ip ?? $nas->management_ip,
            ])->values()->all();
    }
}
