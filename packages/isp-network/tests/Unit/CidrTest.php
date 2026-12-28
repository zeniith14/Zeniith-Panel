<?php

namespace Tests\Unit;

use Modules\IspNetwork\Support\Network\Cidr;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CidrTest extends TestCase
{
    public function test_it_computes_network_broadcast_and_usable_range(): void
    {
        $cidr = Cidr::parse('198.18.100.13/29');

        $this->assertSame('198.18.100.8/29', $cidr->toString());
        $this->assertSame('198.18.100.15', $cidr->broadcastAddress());
        $this->assertSame('198.18.100.9', $cidr->firstUsable());
        $this->assertSame('198.18.100.14', $cidr->lastUsable());
        $this->assertSame(6, $cidr->usableCount());
        $this->assertSame(8, $cidr->size());
    }

    public function test_point_to_point_and_host_networks_use_every_address(): void
    {
        $this->assertSame(2, Cidr::parse('10.0.0.0/31')->usableCount());
        $this->assertSame(1, Cidr::parse('10.0.0.5/32')->usableCount());
        $this->assertSame('10.0.0.0', Cidr::parse('10.0.0.0/31')->firstUsable());
    }

    public function test_containment_and_overlap(): void
    {
        $block = Cidr::parse('198.18.0.0/22');

        $this->assertTrue($block->contains(Cidr::parse('198.18.3.0/24')));
        $this->assertFalse($block->contains(Cidr::parse('198.18.4.0/24')));
        $this->assertFalse(Cidr::parse('198.18.3.0/24')->contains($block));
        $this->assertTrue($block->overlaps(Cidr::parse('198.18.2.128/25')));
        $this->assertTrue(Cidr::parse('198.18.2.128/25')->overlaps($block));
        $this->assertFalse($block->overlaps(Cidr::parse('198.18.4.0/24')));
        $this->assertTrue($block->containsAddress('198.18.2.7'));
        $this->assertFalse($block->containsUsableAddress('198.18.0.0'));
        $this->assertFalse($block->containsUsableAddress('198.18.3.255'));
        $this->assertTrue($block->containsUsableAddress('198.18.3.254'));
    }

    /** @return array<string, array{0: string}> */
    public static function invalid(): array
    {
        return ['no prefix' => ['10.0.0.0'], 'bad prefix' => ['10.0.0.0/33'], 'bad ip' => ['300.1.1.1/24'], 'text' => ['abc'], 'ipv6' => ['::1/64']];
    }

    #[DataProvider('invalid')]
    public function test_invalid_networks_are_rejected(string $value): void
    {
        $this->assertFalse(Cidr::isValid($value));
        $this->expectException(InvalidArgumentException::class);
        Cidr::parse($value);
    }

    public function test_the_whole_address_space_and_extremes_work(): void
    {
        $all = Cidr::parse('0.0.0.0/0');

        $this->assertSame(4294967296, $all->size());
        $this->assertTrue($all->containsAddress('255.255.255.255'));
        $this->assertSame('255.255.255.255', $all->broadcastAddress());
    }
}
