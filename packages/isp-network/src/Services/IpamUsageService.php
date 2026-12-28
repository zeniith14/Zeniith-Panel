<?php

namespace Modules\IspNetwork\Services;

use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Support\Network\Cidr;
use Illuminate\Support\Collection;

/**
 * Utilizzo reale degli indirizzi, calcolato dalla dimensione delle reti (non dal numero
 * di righe inserite): capacità utilizzabile, IP assegnati/riservati e blocchi ceduti
 * ai clienti come subnet.
 */
class IpamUsageService
{
    /**
     * @return array{blocks_total: int, subnets_total: int, ips_assigned: int, ips_free: int, ips_capacity: int}
     */
    public function summary(): array
    {
        $usage = $this->operationalUsage();

        return [
            'blocks_total' => IpBlock::query()->count(),
            'subnets_total' => $usage->count(),
            'ips_assigned' => (int) $usage->sum('used'),
            'ips_free' => (int) $usage->sum('free'),
            'ips_capacity' => (int) $usage->sum('capacity'),
        ];
    }

    /**
     * Uso per subnet operativa, indicizzato per id subnet.
     *
     * @return Collection<int, array{capacity: int, used: int, free: int, percent: int}>
     */
    public function operationalUsage(): Collection
    {
        $subnets = IpSubnet::query()->operational()->get(['id', 'cidr', 'gateway']);

        $usedAddresses = IpAddress::query()->whereIn('ip_subnet_id', $subnets->pluck('id'))->where('status', '!=', 'free')
            ->selectRaw('ip_subnet_id, count(*) as total')->groupBy('ip_subnet_id')->pluck('total', 'ip_subnet_id');

        $customerBlocks = IpSubnet::query()->customer()->where('status', 'assigned')->whereIn('parent_subnet_id', $subnets->pluck('id'))
            ->get(['parent_subnet_id', 'cidr'])
            ->groupBy('parent_subnet_id')
            ->map(fn (Collection $rows) => $rows->sum(fn (IpSubnet $row) => Cidr::parse($row->cidr)->size()));

        return $subnets->mapWithKeys(function (IpSubnet $subnet) use ($usedAddresses, $customerBlocks): array {
            $cidr = Cidr::parse($subnet->cidr);
            $capacity = $cidr->usableCount() - (($subnet->gateway && $cidr->containsUsableAddress($subnet->gateway)) ? 1 : 0);
            $used = (int) ($usedAddresses[$subnet->id] ?? 0) + (int) ($customerBlocks[$subnet->id] ?? 0);
            $free = max(0, $capacity - $used);

            return [$subnet->id => [
                'capacity' => max(0, $capacity), 'used' => $used, 'free' => $free,
                'percent' => $capacity > 0 ? (int) min(100, round(($used / $capacity) * 100)) : 0,
            ]];
        });
    }
}
