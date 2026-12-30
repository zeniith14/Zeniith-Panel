<?php

namespace Modules\Maintenance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Maintenance\Models\Equipment;
use Modules\Maintenance\Models\MaintenanceRequest;

class MaintenanceController extends Controller
{
    public function index(Request $request): View
    {
        $manages = $request->user()->can('maintenance.manage');
        $closed = $request->boolean('closed');

        return view('maintenance::index', [
            'requests' => MaintenanceRequest::query()->with(['equipment:id,name', 'requester:id,name', 'assignee:id,name'])
                ->when(! $manages, fn ($query) => $query->where(fn ($own) => $own->where('requester_id', $request->user()->id)->orWhere('assignee_id', $request->user()->id)))
                ->when($closed, fn ($query) => $query->whereIn('stage', MaintenanceRequest::CLOSED), fn ($query) => $query->whereNotIn('stage', MaintenanceRequest::CLOSED))
                ->latest()->paginate(25)->withQueryString(),
            'equipment' => Equipment::query()->orderByDesc('is_active')->orderBy('name')->get(),
            'users' => $manages ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'manages' => $manages,
            'closed' => $closed,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['nullable', Rule::exists('maintenance_equipment', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        MaintenanceRequest::query()->create($data + ['kind' => 'corrective', 'stage' => 'new', 'requester_id' => $request->user()->id]);

        return back()->with('status', 'Richiesta inviata.');
    }

    public function update(Request $request, MaintenanceRequest $maintenanceRequest): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(MaintenanceRequest::STAGES))],
            'assignee_id' => ['nullable', 'exists:users,id'],
            'scheduled_on' => ['nullable', 'date'],
        ]);
        $closing = in_array($data['stage'], MaintenanceRequest::CLOSED, true);
        $maintenanceRequest->update($data + ['closed_at' => $closing ? ($maintenanceRequest->closed_at ?? now()) : null]);

        return back()->with('status', 'Richiesta aggiornata.');
    }

    public function equipment(Request $request, ?Equipment $equipment = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'serial' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:150'],
            'owner_id' => ['nullable', 'exists:users,id'],
            'period_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'next_on' => ['nullable', 'required_with:period_days', 'date'],
        ], ['next_on.required_with' => 'Per la manutenzione periodica indica anche la prima data.']) + ['is_active' => $request->boolean('is_active')];
        $equipment?->exists ? $equipment->update($data) : Equipment::query()->create($data);

        return back()->with('status', 'Attrezzatura salvata.');
    }
}
