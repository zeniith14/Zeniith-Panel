<?php

namespace Modules\IspProvisioning\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspProvisioning\Http\Requests\RotatePppoeCredentialRequest;
use Modules\IspProvisioning\Http\Requests\StoreServicePlanRequest;
use Modules\IspProvisioning\Http\Requests\StoreSiteAssignmentRequest;
use Modules\IspProvisioning\Http\Requests\TransitionSiteAssignmentRequest;
use Modules\IspProvisioning\Http\Requests\UpdateSiteAssignmentRequest;
use App\Models\AssetAssignment;
use App\Models\Customer;
use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\IpSubnet;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use Modules\IspNetwork\Services\IpamUsageService;
use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspProvisioning\Services\PppoeCredentialService;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerSiteServiceController extends Controller
{
    public function index(Customer $customer, CustomerSite $site): View
    {
        $this->assertSiteBelongsToCustomer($customer, $site);

        return view('isp-provisioning::customer-services.index', [
            'customer' => $customer,
            'site' => $site->load(['assignments.servicePlan', 'assignments.ipAssignment', 'assignments.assetAssignment.asset.profile', 'assignments.statusHistories.changedBy']),
            'servicePlans' => ServicePlan::query()->where('is_active', true)->orderBy('service_type')->orderBy('name')->get(),
            'ipSubnets' => IpSubnet::query()->operational()->orderBy('cidr')->get(),
            'ipUsage' => app(IpamUsageService::class)->operationalUsage(),
            'assetAssignments' => AssetAssignment::query()->with('asset.profile')->where('customer_site_id', $site->id)->whereNull('unassigned_at')->get(),
        ]);
    }

    public function store(StoreSiteAssignmentRequest $request, Customer $customer, CustomerSite $site, PppoeCredentialService $credentials, ProvisioningLifecycleService $lifecycle, IpAssignmentService $ipService): RedirectResponse
    {
        $this->assertSiteBelongsToCustomer($customer, $site);
        $data = $request->validated();
        $plan = ServicePlan::query()->findOrFail($data['service_plan_id']);
        $this->assertResourceOwnership($site, $data['asset_assignment_id'] ?? null);

        [$assignment, $credentialPayload] = DB::transaction(function () use ($site, $plan, $data, $credentials, $request, $lifecycle, $ipService): array {
            $assignment = SiteAssignment::create([
                'customer_site_id' => $site->id,
                'service_plan_id' => $plan->id,
                'asset_assignment_id' => $data['asset_assignment_id'] ?? null,
                'service_type' => $plan->service_type,
                'label' => $data['label'] ?? $plan->name,
                'vlan_id' => $data['vlan_id'] ?? null,
                'status' => 'pending',
                'notes' => $data['notes'] ?? null,
                'created_by_id' => $request->user()->id,
                'updated_by_id' => $request->user()->id,
            ]);
            $ipAssignment = ! empty($data['ip_subnet_id'])
                ? $ipService->assignAddress($assignment, IpSubnet::query()->findOrFail($data['ip_subnet_id']), $data['ip'] ?? null, $data['connection_type'])
                : $ipService->assign($assignment, $data['connection_type'], $data['ip_address_id'] ?? null);
            $credentialPayload = $data['connection_type'] === 'pppoe' ? $credentials->assign($ipAssignment) : null;
            $lifecycle->recordCreation($assignment, $request->user());

            return [$assignment, $credentialPayload];
        });

        return to_route('customer-services.index', [$customer, $site])
            ->with('status', 'Servizio creato correttamente.')
            ->with('pppoe_credentials', $credentialPayload);
    }

    public function update(UpdateSiteAssignmentRequest $request, Customer $customer, CustomerSite $site, SiteAssignment $assignment): RedirectResponse
    {
        $this->assertAssignmentBelongsToSite($customer, $site, $assignment);
        $data = $request->validated();
        $this->assertResourceOwnership($site, $data['asset_assignment_id'] ?? null);
        $plan = ServicePlan::query()->findOrFail($data['service_plan_id']);
        $assignment->update([...$data, 'service_type' => $plan->service_type, 'updated_by_id' => $request->user()->id]);

        return to_route('customer-services.index', [$customer, $site])->with('status', 'Servizio aggiornato.');
    }

    public function transition(TransitionSiteAssignmentRequest $request, Customer $customer, CustomerSite $site, SiteAssignment $assignment, ProvisioningLifecycleService $lifecycle): RedirectResponse
    {
        $this->assertAssignmentBelongsToSite($customer, $site, $assignment);
        $lifecycle->transition($assignment, $request->validated('status'), $request->user(), $request->validated('reason'));

        return to_route('customer-services.index', [$customer, $site])->with('status', 'Stato del servizio aggiornato.');
    }

    public function credentials(Customer $customer, CustomerSite $site, SiteAssignment $assignment): View
    {
        $this->assertAssignmentBelongsToSite($customer, $site, $assignment);
        abort_unless($assignment->ipAssignment?->connection_type === 'pppoe', 404);

        return view('isp-provisioning::customer-services.credentials', compact('customer', 'site', 'assignment'));
    }

    public function rotateCredentials(RotatePppoeCredentialRequest $request, Customer $customer, CustomerSite $site, SiteAssignment $assignment, PppoeCredentialService $credentials): RedirectResponse
    {
        $this->assertAssignmentBelongsToSite($customer, $site, $assignment);
        $payload = DB::transaction(function () use ($assignment, $credentials): array {
            $ipAssignment = IpAssignment::query()->with('site')->lockForUpdate()->findOrFail($assignment->ip_assignment_id);

            return $credentials->rotate($ipAssignment);
        });

        return to_route('customer-services.credentials', [$customer, $site, $assignment])->with('pppoe_credentials', $payload);
    }

    public function storePlan(StoreServicePlanRequest $request, Customer $customer, CustomerSite $site): RedirectResponse
    {
        $this->assertSiteBelongsToCustomer($customer, $site);
        ServicePlan::create($request->validated());

        return to_route('customer-services.index', [$customer, $site])->with('status', 'Piano tariffario creato.');
    }

    private function assertSiteBelongsToCustomer(Customer $customer, CustomerSite $site): void
    {
        abort_unless($site->customer_id === $customer->id, 404);
    }

    private function assertAssignmentBelongsToSite(Customer $customer, CustomerSite $site, SiteAssignment $assignment): void
    {
        $this->assertSiteBelongsToCustomer($customer, $site);
        abort_unless($assignment->customer_site_id === $site->id, 404);
    }

    private function assertResourceOwnership(CustomerSite $site, ?int $assetAssignmentId): void
    {
        if ($assetAssignmentId === null) {
            return;
        }

        $valid = AssetAssignment::query()->whereKey($assetAssignmentId)->where('customer_site_id', $site->id)->whereNull('unassigned_at')->exists();
        if (! $valid) {
            throw ValidationException::withMessages(['asset_assignment_id' => 'L’apparato selezionato non è installato presso questa sede.']);
        }
    }
}
