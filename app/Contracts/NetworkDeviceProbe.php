<?php

namespace App\Contracts;

use App\Services\Network\NetworkProbeException;

interface NetworkDeviceProbe
{
    /**
     * Si collega al dispositivo con le credenziali API e ne legge identità e versione.
     *
     * @return array{identity: ?string, version: ?string, uptime: ?string, board: ?string, model: ?string}
     *
     * @throws NetworkProbeException
     */
    public function probe(string $host, int $port, string $username, string $password, bool $tls, float $timeout = 4.0): array;
}
