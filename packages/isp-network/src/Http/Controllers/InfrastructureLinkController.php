<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\StoreInfrastructureLinkRequest;
use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use App\Support\Network\TopologyLinkData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class InfrastructureLinkController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return view('isp-network::infrastructure.links.index', [
            'links' => InfrastructureLink::query()->with(['sourceNode:id,name', 'targetNode:id,name', 'sourcePort:id,name', 'targetPort:id,name'])->latest('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.links.form', ['link' => new InfrastructureLink(['link_type' => 'ethernet', 'status' => 'active']), ...$this->options(), 'mode' => 'create']);
    }

    public function store(StoreInfrastructureLinkRequest $request): RedirectResponse
    {
        $this->topology->createLink($this->data($request));

        return to_route('infrastructure.links.index')->with('status', 'Link creato.');
    }

    public function edit(InfrastructureLink $link): View
    {
        return view('isp-network::infrastructure.links.form', ['link' => $link, ...$this->options(), 'mode' => 'edit']);
    }

    public function update(StoreInfrastructureLinkRequest $request, InfrastructureLink $link): RedirectResponse
    {
        $this->topology->updateLink($link, $this->data($request));

        return to_route('infrastructure.links.index')->with('status', 'Link aggiornato.');
    }

    public function destroy(InfrastructureLink $link): RedirectResponse
    {
        $this->topology->delete($link);

        return to_route('infrastructure.links.index')->with('status', 'Link eliminato.');
    }

    private function data(StoreInfrastructureLinkRequest $request): TopologyLinkData
    {
        return TopologyLinkData::fromValidated([...$request->validated(), 'is_customer_edge' => $request->boolean('is_customer_edge')]);
    }

    /**
     * @return array{nodes: Collection, ports: Collection}
     */
    private function options(): array
    {
        return [
            'nodes' => InfrastructureNode::query()->orderBy('name')->get(['id', 'name']),
            'ports' => InfrastructureNodePort::query()->with('node:id,name')->orderBy('infra_node_id')->orderBy('name')->get(),
        ];
    }
}
