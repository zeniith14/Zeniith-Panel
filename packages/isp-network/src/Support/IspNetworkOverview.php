<?php

namespace Modules\IspNetwork\Support;

use App\Contracts\NetworkOverview;
use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\NetworkAccessServer;

final class IspNetworkOverview implements NetworkOverview
{
    public function counts(): array
    {
        return [
            'nodes' => InfrastructureNode::query()->count(),
            'pops' => InfrastructurePop::query()->count(),
            'racks' => InfrastructureRack::query()->count(),
            'uplinks' => InfrastructureUplink::query()->count(),
            'links' => InfrastructureLink::query()->count(),
            'bras' => NetworkAccessServer::query()->count(),
            'ip_blocks' => IpBlock::query()->count(),
        ];
    }

    public function popPoints(): array
    {
        return InfrastructurePop::query()->whereNotNull('latitude')->whereNotNull('longitude')
            ->withCount('nodes')->orderBy('name')->get()
            ->map(fn (InfrastructurePop $pop) => [
                'id' => $pop->id, 'lat' => (float) $pop->latitude, 'lng' => (float) $pop->longitude,
                'code' => $pop->slug, 'name' => $pop->name, 'status' => $pop->status, 'pops' => $pop->nodes_count,
                'address' => collect([$pop->address, $pop->city])->filter()->implode(', '),
            ])->all();
    }

    public function brasPoints(): array
    {
        return NetworkAccessServer::query()->with(['pop:id,name,latitude,longitude', 'managementIps'])->get()
            ->filter(fn (NetworkAccessServer $nas) => $nas->pop?->latitude !== null && $nas->pop->longitude !== null)
            ->map(fn (NetworkAccessServer $nas) => [
                'id' => $nas->id, 'lat' => (float) $nas->pop->latitude, 'lng' => (float) $nas->pop->longitude,
                'name' => $nas->name, 'status' => $nas->status, 'pop' => $nas->pop->name,
                'management_ip' => $nas->managementIps->firstWhere('is_primary', true)?->management_ip ?? $nas->management_ip,
            ])->values()->all();
    }
}
