<?php

namespace Modules\IspNetwork\Support\Network;

use InvalidArgumentException;

/**
 * Calcoli su reti IPv4 in notazione CIDR (rete, broadcast, range utilizzabile, contenimento).
 * Immutabile; gli indirizzi sono trattati come interi senza segno a 32 bit.
 */
final readonly class Cidr
{
    private function __construct(public int $network, public int $prefix) {}

    /**
     * @throws InvalidArgumentException
     */
    public static function parse(string $cidr): self
    {
        [$address, $prefix] = array_pad(explode('/', trim($cidr), 2), 2, null);
        $long = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? ip2long($address) : false;
        if ($long === false || filter_var($prefix, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32]]) === false) {
            throw new InvalidArgumentException("CIDR IPv4 non valido: {$cidr}");
        }

        $prefix = (int) $prefix;

        return new self(($long & self::mask($prefix)), $prefix);
    }

    public static function isValid(string $cidr): bool
    {
        try {
            self::parse($cidr);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function networkAddress(): string
    {
        return long2ip($this->network);
    }

    public function broadcastLong(): int
    {
        return $this->network | (~self::mask($this->prefix) & 0xFFFFFFFF);
    }

    public function broadcastAddress(): string
    {
        return long2ip($this->broadcastLong());
    }

    /** Numero totale di indirizzi della rete (incluse rete e broadcast). */
    public function size(): int
    {
        return 2 ** (32 - $this->prefix);
    }

    /** Primo indirizzo assegnabile (per /31 e /32 sono tutti gli indirizzi). */
    public function firstUsableLong(): int
    {
        return $this->prefix >= 31 ? $this->network : $this->network + 1;
    }

    public function lastUsableLong(): int
    {
        return $this->prefix >= 31 ? $this->broadcastLong() : $this->broadcastLong() - 1;
    }

    public function firstUsable(): string
    {
        return long2ip($this->firstUsableLong());
    }

    public function lastUsable(): string
    {
        return long2ip($this->lastUsableLong());
    }

    public function usableCount(): int
    {
        return $this->lastUsableLong() - $this->firstUsableLong() + 1;
    }

    public function containsAddress(string|int $address): bool
    {
        $long = is_int($address) ? $address : ip2long($address);

        return $long !== false && $long >= $this->network && $long <= $this->broadcastLong();
    }

    public function containsUsableAddress(string|int $address): bool
    {
        $long = is_int($address) ? $address : ip2long($address);

        return $long !== false && $long >= $this->firstUsableLong() && $long <= $this->lastUsableLong();
    }

    public function contains(self $other): bool
    {
        return $other->prefix >= $this->prefix && $this->containsAddress($other->network);
    }

    public function overlaps(self $other): bool
    {
        return $this->network <= $other->broadcastLong() && $other->network <= $this->broadcastLong();
    }

    public function toString(): string
    {
        return $this->networkAddress().'/'.$this->prefix;
    }

    private static function mask(int $prefix): int
    {
        return $prefix === 0 ? 0 : ((-1 << (32 - $prefix)) & 0xFFFFFFFF);
    }
}
