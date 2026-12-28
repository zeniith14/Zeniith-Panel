<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\GeneratesUniqueSlugs;
use Modules\IspNetwork\Http\Requests\StoreInfrastructurePopRequest;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InfrastructurePopController extends Controller
{
    use GeneratesUniqueSlugs;

    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return view('isp-network::infrastructure.pops.index', [
            'pops' => InfrastructurePop::query()->withCount(['racks', 'nodes', 'networkAccessServers'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.pops.form', ['pop' => new InfrastructurePop(['status' => 'active', 'country' => 'Italia']), 'mode' => 'create']);
    }

    public function store(StoreInfrastructurePopRequest $request): RedirectResponse
    {
        $data = $request->validated();
        InfrastructurePop::query()->create([
            ...$data,
            'slug' => $this->uniqueSlug('infra_pops', $data['slug'] ?? null, $data['name']),
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        return to_route('infrastructure.pops.index')->with('status', 'POP creato.');
    }

    public function edit(InfrastructurePop $pop): View
    {
        return view('isp-network::infrastructure.pops.form', ['pop' => $pop, 'mode' => 'edit']);
    }

    public function update(StoreInfrastructurePopRequest $request, InfrastructurePop $pop): RedirectResponse
    {
        $data = $request->validated();
        $pop->update([
            ...$data,
            'slug' => $this->uniqueSlug('infra_pops', $data['slug'] ?? null, $data['name'], $pop->id),
            'updated_by' => Auth::id(),
        ]);

        return to_route('infrastructure.pops.index')->with('status', 'POP aggiornato.');
    }

    public function destroy(InfrastructurePop $pop): RedirectResponse
    {
        $this->topology->delete($pop);

        return to_route('infrastructure.pops.index')->with('status', 'POP eliminato.');
    }
}
