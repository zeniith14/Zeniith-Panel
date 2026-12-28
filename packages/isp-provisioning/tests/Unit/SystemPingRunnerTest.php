<?php

namespace Tests\Unit;

use Modules\IspProvisioning\Services\Network\SystemPingRunner;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class SystemPingRunnerTest extends TestCase
{
    private function parse(string $method, string $raw): mixed
    {
        return (new ReflectionMethod(SystemPingRunner::class, $method))->invoke(new SystemPingRunner, $raw);
    }

    public function test_it_parses_linux_output(): void
    {
        $raw = "2 packets transmitted, 2 received, 0% packet loss, time 1001ms\nrtt min/avg/max/mdev = 1.100/3.450/5.800/2.350 ms";

        $this->assertSame(3.45, $this->parse('latency', $raw));
        $this->assertSame(0, $this->parse('packetLoss', $raw));
        $this->assertSame(50, $this->parse('packetLoss', '2 packets transmitted, 1 received, 50% packet loss, time 1001ms'));
        $this->assertSame(100, $this->parse('packetLoss', '2 packets transmitted, 0 received, 100% packet loss'));
    }

    public function test_it_parses_windows_output(): void
    {
        $raw = "Pacchetti: Trasmessi = 2, Ricevuti = 2, Persi = 0 (0% persi),\nMinimo = 10ms, Massimo = 14ms, Media = 12ms";

        $this->assertSame(12.0, $this->parse('latency', $raw));
        $this->assertSame(0, $this->parse('packetLoss', $raw));
    }

    public function test_an_invalid_address_is_never_executed(): void
    {
        $result = (new SystemPingRunner)->ping('1.2.3.4; rm -rf /');

        $this->assertFalse($result['ok']);
        $this->assertSame('', $result['raw']);
    }
}
