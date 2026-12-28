<?php

namespace App\Services\Network;

use App\Contracts\NetworkDeviceProbe;

/**
 * Sonda minimale per l'API RouterOS (MikroTik, porte 8728 / 8729 TLS): login in chiaro
 * (RouterOS >= 6.43) e lettura di identità e risorse. Sola lettura: non modifica nulla
 * sul dispositivo. Con TLS il certificato non viene verificato, perché sui router è
 * quasi sempre autofirmato.
 */
class RouterosApiProbe implements NetworkDeviceProbe
{
    public function probe(string $host, int $port, string $username, string $password, bool $tls, float $timeout = 4.0): array
    {
        $socket = $this->open($host, $port, $tls, $timeout);

        try {
            $login = $this->command($socket, ['/login', '=name='.$username, '=password='.$password]);
            $this->assertNotTrap($login, NetworkProbeException::AUTH);

            $identity = $this->command($socket, ['/system/identity/print']);
            $resource = $this->command($socket, ['/system/resource/print']);
        } finally {
            fclose($socket);
        }

        $identityRow = $this->firstRow($identity);
        $resourceRow = $this->firstRow($resource);

        return [
            'identity' => $identityRow['name'] ?? null,
            'version' => $resourceRow['version'] ?? null,
            'uptime' => $resourceRow['uptime'] ?? null,
            'board' => $resourceRow['board-name'] ?? null,
            'model' => $resourceRow['platform'] ?? null,
        ];
    }

    /**
     * @return resource
     */
    protected function open(string $host, int $port, bool $tls, float $timeout)
    {
        $context = stream_context_create($tls ? ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]] : []);
        $socket = @stream_socket_client(($tls ? 'ssl' : 'tcp')."://{$host}:{$port}", $errorCode, $errorMessage, $timeout, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            throw new NetworkProbeException("Impossibile collegarsi a {$host}:{$port} ({$errorMessage}).", NetworkProbeException::CONNECTION);
        }
        stream_set_timeout($socket, (int) ceil($timeout));

        return $socket;
    }

    /**
     * @param  resource  $socket
     * @param  list<string>  $words
     * @return list<list<string>> Frasi di risposta (ognuna è un elenco di parole).
     */
    protected function command($socket, array $words): array
    {
        $payload = '';
        foreach ($words as $word) {
            $payload .= $this->encodeLength(strlen($word)).$word;
        }
        fwrite($socket, $payload."\x00");

        $sentences = [];
        while (true) {
            $sentence = $this->readSentence($socket);
            $sentences[] = $sentence;
            $type = $sentence[0] ?? '';
            if ($type === '!done' || $type === '!fatal') {
                return $sentences;
            }
        }
    }

    /**
     * @param  resource  $socket
     * @return list<string>
     */
    protected function readSentence($socket): array
    {
        $words = [];
        while (($length = $this->readLength($socket)) > 0) {
            $words[] = $this->readBytes($socket, $length);
        }

        return $words;
    }

    protected function encodeLength(int $length): string
    {
        return match (true) {
            $length < 0x80 => chr($length),
            $length < 0x4000 => pack('n', $length | 0x8000),
            $length < 0x200000 => substr(pack('N', $length | 0xC00000), 1),
            $length < 0x10000000 => pack('N', $length | 0xE0000000),
            default => "\xF0".pack('N', $length),
        };
    }

    /**
     * @param  resource  $socket
     */
    protected function readLength($socket): int
    {
        $first = ord($this->readBytes($socket, 1));

        return match (true) {
            $first < 0x80 => $first,
            ($first & 0xC0) === 0x80 => (($first & 0x3F) << 8) | ord($this->readBytes($socket, 1)),
            ($first & 0xE0) === 0xC0 => (($first & 0x1F) << 16) | (ord($this->readBytes($socket, 1)) << 8) | ord($this->readBytes($socket, 1)),
            ($first & 0xF0) === 0xE0 => (($first & 0x0F) << 24) | (ord($this->readBytes($socket, 1)) << 16) | (ord($this->readBytes($socket, 1)) << 8) | ord($this->readBytes($socket, 1)),
            default => (int) unpack('N', $this->readBytes($socket, 4))[1],
        };
    }

    /**
     * @param  resource  $socket
     */
    protected function readBytes($socket, int $length): string
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = fread($socket, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);
                throw new NetworkProbeException($meta['timed_out'] ? 'Il dispositivo non ha risposto in tempo.' : 'Connessione chiusa dal dispositivo.', NetworkProbeException::CONNECTION);
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * @param  list<list<string>>  $sentences
     */
    protected function assertNotTrap(array $sentences, string $reason): void
    {
        foreach ($sentences as $sentence) {
            if (in_array($sentence[0] ?? '', ['!trap', '!fatal'], true)) {
                $message = collect($sentence)->first(fn (string $word) => str_starts_with($word, '=message='));

                throw new NetworkProbeException($message !== null ? substr($message, 9) : 'Autenticazione rifiutata.', $reason);
            }
        }
    }

    /**
     * @param  list<list<string>>  $sentences
     * @return list<array<string, string>> Una riga per ogni frase "!re".
     */
    protected function rows(array $sentences): array
    {
        $rows = [];
        foreach ($sentences as $sentence) {
            if (($sentence[0] ?? '') !== '!re') {
                continue;
            }
            $row = [];
            foreach (array_slice($sentence, 1) as $word) {
                if (str_starts_with($word, '=') && ($pos = strpos($word, '=', 1)) !== false) {
                    $row[substr($word, 1, $pos - 1)] = substr($word, $pos + 1);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  list<list<string>>  $sentences
     * @return array<string, string>
     */
    protected function firstRow(array $sentences): array
    {
        return $this->rows($sentences)[0] ?? [];
    }
}
