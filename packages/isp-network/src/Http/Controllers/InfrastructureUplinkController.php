<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\StoreInfrastructureUplinkRequest;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InfrastructureUplinkController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return view('isp-network::infrastructure.uplinks.index', [
            'uplinks' => InfrastructureUplink::query()->with(['sourcePop:id,name', 'targetPop:id,name', 'sourceNode:id,name', 'targetNode:id,name'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.uplinks.form', ['uplink' => new InfrastructureUplink(['status' => 'active']), ...$this->options(), 'mode' => 'create']);
    }

    public function store(StoreInfrastructureUplinkRequest $request): RedirectResponse
    {
        InfrastructureUplink::query()->create([...$request->validated(), 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);

        return to_route('infrastructure.uplinks.index')->with('status', 'Uplink creato.');
    }

    public function edit(InfrastructureUplink $uplink): View
    {
        return view('isp-network::infrastructure.uplinks.form', ['uplink' => $uplink, ...$this->options(), 'mode' => 'edit']);
    }

    public function update(StoreInfrastructureUplinkRequest $request, InfrastructureUplink $uplink): RedirectResponse
    {
        $uplink->update([...$request->validated(), 'updated_by' => Auth::id()]);

        return to_route('infrastructure.uplinks.index')->with('status', 'Uplink aggiornato.');
    }

    public function destroy(InfrastructureUplink $uplink): RedirectResponse
    {
        $this->topology->delete($uplink);

        return to_route('infrastructure.uplinks.index')->with('status', 'Uplink eliminato.');
    }

    /**
     * @return array{pops: Collection, nodes: Collection}
     */
    private function options(): array
    {
        return [
            'pops' => InfrastructurePop::query()->orderBy('name')->get(['id', 'name']),
            'nodes' => InfrastructureNode::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
