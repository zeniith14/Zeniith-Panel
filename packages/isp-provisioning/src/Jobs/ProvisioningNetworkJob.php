<?php

namespace Modules\IspProvisioning\Jobs;

use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

abstract class ProvisioningNetworkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $siteAssignmentId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    final public function handle(NetworkProvisioningAdapterInterface $adapter, ProvisioningLifecycleService $lifecycle): void
    {
        $assignment = SiteAssignment::query()->with('ipAssignment')->findOrFail($this->siteAssignmentId);

        if ($assignment->ipAssignment === null || $assignment->ipAssignment->connection_type !== 'pppoe') {
            return;
        }

        $this->perform($adapter, $assignment);
        $this->afterSuccessfulProvisioning($lifecycle, $assignment);
    }

    public function failed(Throwable $exception): void
    {
        $assignment = SiteAssignment::query()->find($this->siteAssignmentId);

        if ($assignment !== null) {
            app(ProvisioningLifecycleService::class)->markError(
                $assignment,
                'Provisioning di rete non riuscito: '.$exception->getMessage(),
            );
        }
    }

    abstract protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void;

    protected function afterSuccessfulProvisioning(ProvisioningLifecycleService $lifecycle, SiteAssignment $assignment): void {}
}
