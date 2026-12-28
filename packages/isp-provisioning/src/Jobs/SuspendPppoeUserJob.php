<?php

namespace Modules\IspProvisioning\Jobs;

use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use App\Models\SiteAssignment;

class SuspendPppoeUserJob extends ProvisioningNetworkJob
{
    protected function perform(NetworkProvisioningAdapterInterface $adapter, SiteAssignment $assignment): void
    {
        $adapter->suspendPppoeUser($assignment, $assignment->ipAssignment);
    }
}
