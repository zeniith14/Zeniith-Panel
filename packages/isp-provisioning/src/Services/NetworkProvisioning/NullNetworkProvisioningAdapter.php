<?php

namespace Modules\IspProvisioning\Services\NetworkProvisioning;

use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use Modules\IspNetwork\Models\IpAssignment;
use App\Models\SiteAssignment;
use RuntimeException;

class NullNetworkProvisioningAdapter implements NetworkProvisioningAdapterInterface
{
    public function createPppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void
    {
        $this->notConfigured();
    }

    public function suspendPppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void
    {
        $this->notConfigured();
    }

    public function reactivatePppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void
    {
        $this->notConfigured();
    }

    public function terminatePppoeUser(SiteAssignment $assignment, IpAssignment $ipAssignment): void
    {
        $this->notConfigured();
    }

    private function notConfigured(): never
    {
        throw new RuntimeException('Nessun adapter di provisioning di rete è configurato.');
    }
}
