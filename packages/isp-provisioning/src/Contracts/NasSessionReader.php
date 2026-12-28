<?php

namespace Modules\IspProvisioning\Contracts;

use App\Services\Network\NetworkProbeException;

interface NasSessionReader
{
    /**
     * Legge dal BRAS/NAS la sessione PPPoE attiva di una username (/ppp/active).
     * Array vuoto se la sessione non esiste.
     *
     * @return array{name?: string, address?: ?string, caller_id?: ?string, uptime?: ?string, service?: ?string, encoding?: ?string, session_id?: ?string}
     *
     * @throws NetworkProbeException
     */
    public function pppoeSession(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array;

    /**
     * Ping eseguito dal BRAS/NAS verso un IPv4.
     *
     * @return array{sent: int, received: int, packet_loss: int, min_ms: ?float, avg_ms: ?float, max_ms: ?float}
     *
     * @throws NetworkProbeException
     */
    public function ping(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $ip, int $count = 4, float $timeout = 8.0): array;
}
