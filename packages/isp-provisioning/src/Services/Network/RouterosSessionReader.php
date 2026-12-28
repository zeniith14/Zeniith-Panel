<?php

namespace Modules\IspProvisioning\Services\Network;

use App\Services\Network\NetworkProbeException;
use App\Services\Network\RouterosApiProbe;
use Modules\IspProvisioning\Contracts\NasSessionReader;

/**
 * Sessione PPPoE attiva (/ppp/active) e ping (/ping) eseguiti dal BRAS MikroTik.
 * Sola lettura, riusa il client API della sonda.
 */
class RouterosSessionReader extends RouterosApiProbe implements NasSessionReader
{
    public function pppoeSession(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
    {
        $socket = $this->open($host, $port, $tls, $timeout);

        try {
            $login = $this->command($socket, ['/login', '=name='.$apiUser, '=password='.$apiPassword]);
            $this->assertNotTrap($login, NetworkProbeException::AUTH);

            $reply = $this->command($socket, ['/ppp/active/print', '?name='.$pppoeUsername, '?service=pppoe']);
            $this->assertNotTrap($reply, NetworkProbeException::PROTOCOL);
            $row = $this->firstRow($reply);
        } finally {
            fclose($socket);
        }

        if ($row === []) {
            return [];
        }

        return [
            'name' => $row['name'] ?? $pppoeUsername,
            'address' => $row['address'] ?? null,
            'caller_id' => $row['caller-id'] ?? null,
            'uptime' => $row['uptime'] ?? null,
            'service' => $row['service'] ?? null,
            'encoding' => $row['encoding'] ?? null,
            'session_id' => $row['session-id'] ?? null,
        ];
    }

    public function ping(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $ip, int $count = 4, float $timeout = 8.0): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new NetworkProbeException("Indirizzo {$ip} non valido per il ping.");
        }

        $socket = $this->open($host, $port, $tls, $timeout);

        try {
            $login = $this->command($socket, ['/login', '=name='.$apiUser, '=password='.$apiPassword]);
            $this->assertNotTrap($login, NetworkProbeException::AUTH);

            $reply = $this->command($socket, ['/ping', '=address='.$ip, '=count='.$count]);
            $this->assertNotTrap($reply, NetworkProbeException::PROTOCOL);
        } finally {
            fclose($socket);
        }

        // Ogni "!re" è un pacchetto con i contatori cumulativi: l'ultimo è il riepilogo.
        $rows = $this->rows($reply);
        $last = $rows === [] ? [] : $rows[array_key_last($rows)];

        $sent = (int) ($last['sent'] ?? $count);

        return [
            'sent' => $sent,
            'received' => (int) ($last['received'] ?? 0),
            'packet_loss' => (int) ($last['packet-loss'] ?? 100),
            'min_ms' => $this->milliseconds($last['min-rtt'] ?? null),
            'avg_ms' => $this->milliseconds($last['avg-rtt'] ?? null),
            'max_ms' => $this->milliseconds($last['max-rtt'] ?? null),
        ];
    }

    /** RouterOS restituisce "12ms" (o "1ms234us" nelle versioni recenti). */
    private function milliseconds(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $total = 0.0;
        if (preg_match('/(\d+)ms/', $value, $m) === 1) {
            $total += (float) $m[1];
        }
        if (preg_match('/(\d+)us/', $value, $m) === 1) {
            $total += (float) $m[1] / 1000;
        }
        if ($total === 0.0 && is_numeric($value)) {
            return (float) $value;
        }

        return $total;
    }
}
