<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\GeneratesUniqueSlugs;
use Modules\IspNetwork\Http\Requests\StoreInfrastructureNodeRequest;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Nodi: gli apparati di rete (router, switch, OLT...) con le loro porte.
 */
class InfrastructureNodeController extends Controller
{
    use GeneratesUniqueSlugs;

    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        $nodes = InfrastructureNode::query()->with(['pop:id,name', 'rack:id,name'])->withCount('ports')->orderBy('node_type')->orderBy('name')->get();

        return view('isp-network::infrastructure.nodes.index', [
            'nodes' => $nodes,
            'countsByType' => $nodes->countBy('node_type'),
            'activeCount' => $nodes->where('status', 'active')->count(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.nodes.form', [
            'node' => new InfrastructureNode(['node_type' => 'router', 'status' => 'active']),
            ...$this->options(),
            'mode' => 'create',
        ]);
    }

    public function store(StoreInfrastructureNodeRequest $request): RedirectResponse
    {
        $data = $request->validated();
        InfrastructureNode::query()->create([
            ...$data,
            'slug' => $this->uniqueSlug('infra_nodes', $data['slug'] ?? null, $data['name']),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return to_route('infrastructure.nodes.index')->with('status', 'Nodo creato.');
    }

    public function edit(InfrastructureNode $node): View
    {
        return view('isp-network::infrastructure.nodes.form', ['node' => $node, ...$this->options(), 'mode' => 'edit']);
    }

    public function update(StoreInfrastructureNodeRequest $request, InfrastructureNode $node): RedirectResponse
    {
        $data = $request->validated();
        $node->update([
            ...$data,
            'slug' => $this->uniqueSlug('infra_nodes', $data['slug'] ?? null, $data['name'], $node->id),
            'updated_by' => Auth::id(),
        ]);

        return to_route('infrastructure.nodes.index')->with('status', 'Nodo aggiornato.');
    }

    public function destroy(InfrastructureNode $node): RedirectResponse
    {
        $this->topology->delete($node);

        return to_route('infrastructure.nodes.index')->with('status', 'Nodo eliminato.');
    }

    /**
     * @return array{pops: Collection, racks: Collection}
     */
    private function options(): array
    {
        return [
            'pops' => InfrastructurePop::query()->orderBy('name')->get(['id', 'name']),
            'racks' => InfrastructureRack::query()->with('pop:id,name')->orderBy('name')->get(['id', 'name', 'infra_pop_id']),
        ];
    }
}
