<?php

namespace Modules\IspProvisioning\Services\Network;

use App\Services\Network\NetworkProbeException;
use App\Services\Network\RouterosApiProbe;
use Modules\IspProvisioning\Contracts\NasTrafficReader;

/**
 * Legge il traffico istantaneo di un'interfaccia PPPoE dinamica sul BRAS MikroTik
 * (/interface/monitor-traffic once). Sola lettura, riusa il client API della sonda.
 *
 * L'interfaccia non si dà per scontata: si cerca prima per nome esatto (`<pppoe-utente>`),
 * poi senza parentesi, infine tra le interfacce PPPoE per nome o commento. Così un BRAS
 * con un naming diverso dal predefinito continua a funzionare.
 */
class RouterosTrafficReader extends RouterosApiProbe implements NasTrafficReader
{
    public function pppoeTraffic(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
    {
        $socket = $this->open($host, $port, $tls, $timeout);

        try {
            $login = $this->command($socket, ['/login', '=name='.$apiUser, '=password='.$apiPassword]);
            $this->assertNotTrap($login, NetworkProbeException::AUTH);

            $interface = $this->resolveInterface($socket, $pppoeUsername);
            if ($interface === null) {
                throw new NetworkProbeException("Interfaccia PPPoE di {$pppoeUsername} non trovata sul BRAS: la sessione potrebbe non essere attiva su questo apparato.", NetworkProbeException::PROTOCOL);
            }

            $reply = $this->command($socket, ['/interface/monitor-traffic', '=interface='.$interface, '=once=']);
            foreach ($reply as $sentence) {
                if (($sentence[0] ?? '') === '!trap') {
                    throw new NetworkProbeException("Lettura del traffico su {$interface} rifiutata dal BRAS.", NetworkProbeException::PROTOCOL);
                }
            }
            $row = $this->firstRow($reply);
        } finally {
            fclose($socket);
        }

        if ($row === []) {
            throw new NetworkProbeException("Nessun dato di traffico per {$interface}.", NetworkProbeException::PROTOCOL);
        }

        // Sul BRAS rx = ciò che arriva dal cliente (upload), tx = ciò che va al cliente (download).
        return [
            'interface' => $row['name'] ?? $interface,
            'download_bps' => (int) ($row['tx-bits-per-second'] ?? 0),
            'upload_bps' => (int) ($row['rx-bits-per-second'] ?? 0),
            'download_pps' => (int) ($row['tx-packets-per-second'] ?? 0),
            'upload_pps' => (int) ($row['rx-packets-per-second'] ?? 0),
        ];
    }

    /**
     * @param  resource  $socket
     */
    private function resolveInterface($socket, string $username): ?string
    {
        foreach (["<pppoe-{$username}>", "pppoe-{$username}"] as $name) {
            $row = $this->firstRow($this->command($socket, ['/interface/print', '?name='.$name, '=.proplist=name']));
            if (($row['name'] ?? '') !== '') {
                return $row['name'];
            }
        }

        $needle = mb_strtolower($username);
        foreach ($this->rows($this->command($socket, ['/interface/print', '?type=pppoe-in', '=.proplist=name,comment'])) as $row) {
            foreach ([$row['name'] ?? '', $row['comment'] ?? ''] as $value) {
                if ($value !== '' && str_contains(mb_strtolower($value), $needle)) {
                    return $row['name'] ?? null;
                }
            }
        }

        return null;
    }
}
