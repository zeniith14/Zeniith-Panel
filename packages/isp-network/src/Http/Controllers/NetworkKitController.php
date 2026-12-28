<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\StoreBrasManagementIpRequest;
use Modules\IspNetwork\Http\Requests\StoreNetworkKitRequest;
use Modules\IspNetwork\Http\Requests\UpdateSubnetPoolRequest;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkBrasManagementIp;
use Modules\IspNetwork\Models\NetworkKit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kit di rete, IP di management dei BRAS/NAS e assegnazione delle subnet ai pool dedicati.
 */
class NetworkKitController extends Controller
{
    public function store(StoreNetworkKitRequest $request): RedirectResponse
    {
        NetworkKit::query()->create([...$request->safe()->except('is_active'), 'is_active' => $request->boolean('is_active', true)]);

        return to_route('infrastructure.network-access-servers.index')->with('status', 'Kit di rete creato.');
    }

    public function update(StoreNetworkKitRequest $request, NetworkKit $kit): RedirectResponse
    {
        $kit->update([...$request->safe()->except('is_active'), 'is_active' => $request->boolean('is_active')]);

        return to_route('infrastructure.network-access-servers.index')->with('status', 'Kit di rete aggiornato.');
    }

    public function destroy(NetworkKit $kit): RedirectResponse
    {
        if ($kit->subnets()->exists()) {
            throw ValidationException::withMessages(['kit' => "Il kit {$kit->code} ha ancora subnet associate."]);
        }
        $kit->delete();

        return to_route('infrastructure.network-access-servers.index')->with('status', 'Kit di rete eliminato.');
    }

    public function storeManagementIp(StoreBrasManagementIpRequest $request, NetworkAccessServer $bras): RedirectResponse
    {
        DB::transaction(function () use ($request, $bras): void {
            $bras = NetworkAccessServer::query()->lockForUpdate()->findOrFail($bras->id);
            $isPrimary = $request->boolean('is_primary') || ! $bras->managementIps()->exists();
            if ($isPrimary) {
                $bras->managementIps()->update(['is_primary' => false]);
            }
            $bras->managementIps()->create([...$request->safe()->except('is_primary'), 'is_primary' => $isPrimary]);
        });

        return to_route('infrastructure.network-access-servers.index')->with('status', 'IP di management aggiunto.');
    }

    public function destroyManagementIp(NetworkAccessServer $bras, NetworkBrasManagementIp $managementIp): RedirectResponse
    {
        DB::transaction(function () use ($bras, $managementIp): void {
            $managementIp->delete();
            // Un BRAS con IP di management ne mantiene sempre uno primario.
            if (! $bras->managementIps()->where('is_primary', true)->exists()) {
                $bras->managementIps()->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });

        return to_route('infrastructure.network-access-servers.index')->with('status', 'IP di management rimosso.');
    }

    public function updateSubnetPool(UpdateSubnetPoolRequest $request, IpSubnet $subnet): RedirectResponse
    {
        $subnet->update($request->validated());

        return to_route('ip-inventory.index')->with('status', 'Pool della subnet aggiornato.');
    }
}
