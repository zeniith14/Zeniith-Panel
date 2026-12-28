<?php

namespace Modules\IspProvisioning\Contracts;

interface PingRunner
{
    /**
     * Esegue un ping dal server verso un IPv4.
     *
     * @return array{ok: bool, latency_ms: ?float, packet_loss: ?int, raw: string, available: bool}
     */
    public function ping(string $ip): array;
}
