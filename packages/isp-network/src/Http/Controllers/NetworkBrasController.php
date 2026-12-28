<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Contracts\NetworkDeviceProbe;
use App\Http\Controllers\Concerns\GeneratesUniqueSlugs;
use Modules\IspNetwork\Http\Requests\StoreNetworkBrasRequest;
use Modules\IspNetwork\Models\FreeRadiusServer;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkKit;
use App\Services\Network\NetworkProbeException;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * BRAS / NAS: anagrafica, credenziali API cifrate, IP di gestione e prova di connessione.
 */
class NetworkBrasController extends Controller
{
    use GeneratesUniqueSlugs;

    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return view('isp-network::infrastructure.bras.index', [
            'brasList' => NetworkAccessServer::query()->with(['pop:id,name', 'managementIps'])->withCount('subnets')->orderBy('name')->get(),
            'kits' => NetworkKit::query()->withCount('subnets')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.bras.form', ['bras' => new NetworkAccessServer(['device_type' => 'mikrotik', 'status' => 'active']), ...$this->options(), 'mode' => 'create']);
    }

    public function store(StoreNetworkBrasRequest $request): RedirectResponse
    {
        $data = $this->payload($request);
        $bras = NetworkAccessServer::query()->create([...$data, 'code' => $this->uniqueSlug('network_access_servers', $data['code'] ?? null, $data['name'], null, 'code')]);

        return to_route('infrastructure.bras.edit', $bras)->with('status', 'BRAS / NAS creato. Ora puoi aggiungere gli IP di gestione.');
    }

    public function edit(NetworkAccessServer $bras): View
    {
        return view('isp-network::infrastructure.bras.form', ['bras' => $bras->load('managementIps'), ...$this->options(), 'mode' => 'edit']);
    }

    public function update(StoreNetworkBrasRequest $request, NetworkAccessServer $bras): RedirectResponse
    {
        $data = $this->payload($request);
        if (blank($data['api_password'] ?? null)) {
            unset($data['api_password']);
        }
        $bras->update([...$data, 'code' => $this->uniqueSlug('network_access_servers', $data['code'] ?? $bras->code, $data['name'], $bras->id, 'code')]);

        return to_route('infrastructure.bras.index')->with('status', 'BRAS / NAS aggiornato.');
    }

    public function toggle(NetworkAccessServer $bras): RedirectResponse
    {
        $bras->update(['status' => $bras->status === 'active' ? 'maintenance' : 'active']);

        return to_route('infrastructure.bras.index')->with('status', "BRAS / NAS «{$bras->name}» ora in stato {$bras->status}.");
    }

    public function destroy(NetworkAccessServer $bras): RedirectResponse
    {
        $this->topology->delete($bras);

        return to_route('infrastructure.bras.index')->with('status', 'BRAS / NAS eliminato.');
    }

    public function testConnection(NetworkAccessServer $bras, NetworkDeviceProbe $probe): JsonResponse
    {
        $host = trim((string) ($bras->management_ip ?: $bras->hostname));
        if ($host === '') {
            return response()->json(['success' => false, 'message' => 'Nessun host o IP di gestione configurato per questo BRAS.'], 422);
        }
        if (blank($bras->api_username) || blank($bras->api_password)) {
            return response()->json(['success' => false, 'message' => 'Credenziali API mancanti o incomplete.'], 422);
        }

        $port = $bras->api_port ?: ($bras->api_ssl ? 8729 : 8728);

        try {
            $result = $probe->probe($host, $port, $bras->api_username, $bras->api_password, $bras->api_ssl);
        } catch (NetworkProbeException $e) {
            return response()->json(['success' => false, 'reason' => $e->reason, 'message' => $e->getMessage()]);
        }

        return response()->json(['success' => true, 'message' => 'Connessione riuscita.', 'data' => [...$result, 'host' => $host, 'port' => $port, 'transport' => $bras->api_ssl ? 'api-ssl' : 'api']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(StoreNetworkBrasRequest $request): array
    {
        return [...$request->validated(), 'api_ssl' => $request->boolean('api_ssl')];
    }

    /**
     * @return array{pops: Collection, radius: Collection}
     */
    private function options(): array
    {
        return [
            'pops' => InfrastructurePop::query()->orderBy('name')->get(['id', 'name']),
            'radius' => FreeRadiusServer::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
