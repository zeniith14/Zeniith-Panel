<?php

namespace Modules\IspNetwork\Http\Controllers;

use App\Http\Controllers\Controller;
use Modules\IspNetwork\Http\Requests\StoreInfrastructureRackRequest;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InfrastructureRackController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return view('isp-network::infrastructure.racks.index', [
            'racks' => InfrastructureRack::query()->with('pop:id,name')->withCount('nodes')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('isp-network::infrastructure.racks.form', ['rack' => new InfrastructureRack(['status' => 'active']), 'pops' => $this->pops(), 'mode' => 'create']);
    }

    public function store(StoreInfrastructureRackRequest $request): RedirectResponse
    {
        InfrastructureRack::query()->create([...$request->validated(), 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);

        return to_route('infrastructure.racks.index')->with('status', 'Rack creato.');
    }

    public function edit(InfrastructureRack $rack): View
    {
        return view('isp-network::infrastructure.racks.form', ['rack' => $rack, 'pops' => $this->pops(), 'mode' => 'edit']);
    }

    public function update(StoreInfrastructureRackRequest $request, InfrastructureRack $rack): RedirectResponse
    {
        $rack->update([...$request->validated(), 'updated_by' => Auth::id()]);

        return to_route('infrastructure.racks.index')->with('status', 'Rack aggiornato.');
    }

    public function destroy(InfrastructureRack $rack): RedirectResponse
    {
        $this->topology->delete($rack);

        return to_route('infrastructure.racks.index')->with('status', 'Rack eliminato.');
    }

    private function pops()
    {
        return InfrastructurePop::query()->orderBy('name')->get(['id', 'name']);
    }
}
