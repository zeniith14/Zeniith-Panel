<?php

namespace Modules\IspProvisioning\Contracts;

use App\Services\Network\NetworkProbeException;

interface NasTrafficReader
{
    /**
     * Legge dal BRAS/NAS il traffico istantaneo della sessione PPPoE di una username.
     *
     * @return array{interface: string, download_bps: int, upload_bps: int, download_pps: int, upload_pps: int}
     *
     * @throws NetworkProbeException
     */
    public function pppoeTraffic(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array;
}
