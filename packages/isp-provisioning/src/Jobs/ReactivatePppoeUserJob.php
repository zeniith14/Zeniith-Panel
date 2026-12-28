<?php

namespace Modules\IspProvisioning\Jobs;

use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;

class ReactivatePppoeUserJob extends ProvisioningNetworkJob
{
    protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void
    {
        $adapter->reactivatePppoeUser($assignment, $assignment->ipAssignment);
    }
}
