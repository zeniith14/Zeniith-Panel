<?php

namespace Modules\IspProvisioning\Jobs;

use App\Models\SiteAssignment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use Throwable;

abstract class ProvisioningNetworkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Senza pausa i tentativi ripartono subito e riempiono il registro. */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $siteAssignmentId) {}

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
