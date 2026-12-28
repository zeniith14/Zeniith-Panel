<?php

namespace Modules\IspProvisioning\Services\Network;

use Modules\IspProvisioning\Contracts\PingRunner;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Ping di sistema (2 pacchetti, timeout 2 s). L'IP è già validato dal chiamante e viene
 * passato come argomento del processo, mai concatenato in una shell.
 */
class SystemPingRunner implements PingRunner
{
    public function ping(string $ip): array
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return ['ok' => false, 'latency_ms' => null, 'packet_loss' => null, 'raw' => '', 'available' => true];
        }

        $command = PHP_OS_FAMILY === 'Windows'
            ? ['ping', '-n', '2', '-w', '2000', $ip]
            : ['ping', '-c', '2', '-W', '2', $ip];

        $process = new Process($command);
        $process->setTimeout(8);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return ['ok' => false, 'latency_ms' => null, 'packet_loss' => 100, 'raw' => 'Timeout', 'available' => true];
        } catch (Throwable) {
            return ['ok' => false, 'latency_ms' => null, 'packet_loss' => null, 'raw' => '', 'available' => false];
        }

        $raw = trim($process->getOutput()."\n".$process->getErrorOutput());
        // 127 = comando non trovato (ping non installato nel container).
        if ($process->getExitCode() === 127 || stripos($raw, 'not found') !== false) {
            return ['ok' => false, 'latency_ms' => null, 'packet_loss' => null, 'raw' => $raw, 'available' => false];
        }

        return [
            'ok' => $process->isSuccessful(),
            'latency_ms' => $this->latency($raw),
            'packet_loss' => $this->packetLoss($raw),
            'raw' => mb_substr($raw, 0, 500),
            'available' => true,
        ];
    }

    private function latency(string $raw): ?float
    {
        // Linux: "rtt min/avg/max/mdev = 1.2/3.4/5.6/0.1 ms" - Windows: "Media = 12ms"
        if (preg_match('#=\s*[\d.]+/([\d.]+)/[\d.]+#', $raw, $m) === 1) {
            return (float) $m[1];
        }
        if (preg_match('/(?:Average|Media)\s*=\s*(\d+)\s*ms/i', $raw, $m) === 1) {
            return (float) $m[1];
        }

        return null;
    }

    private function packetLoss(string $raw): ?int
    {
        if (preg_match('/(\d+(?:\.\d+)?)%\s*(?:packet )?loss/i', $raw, $m) === 1 || preg_match('/\((\d+)%\s*(?:persi|loss)/i', $raw, $m) === 1) {
            return (int) round((float) $m[1]);
        }

        return null;
    }
}
