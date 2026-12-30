<?php

namespace Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Fleet\Models\Deadline;
use Modules\Fleet\Models\Vehicle;

class FleetController extends Controller
{
    public function index(): View
    {
        return view('fleet::index', [
            'vehicles' => Vehicle::query()->with('driver:id,name')->withSum('services as cost_total', 'cost')->orderByDesc('is_active')->orderBy('plate')->paginate(25),
            'expiring' => Deadline::query()->with('vehicle:id,plate')->whereNull('done_on')
                ->where('due_on', '<=', LocalDate::today()->addDays(30))->orderBy('due_on')->get(),
            'today' => LocalDate::today(),
        ]);
    }

    public function show(Vehicle $fleetVehicle): View
    {
        return view('fleet::show', [
            'vehicle' => $fleetVehicle->load(['driver:id,name', 'deadlines' => fn ($query) => $query->orderBy('done_on')->orderBy('due_on'), 'services' => fn ($query) => $query->orderByDesc('performed_on')]),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'today' => LocalDate::today(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vehicle = Vehicle::query()->create($this->vehicle($request));

        return redirect()->route('fleet.show', $vehicle->id)->with('status', 'Veicolo aggiunto.');
    }

    public function update(Request $request, Vehicle $fleetVehicle): RedirectResponse
    {
        $fleetVehicle->update($this->vehicle($request, $fleetVehicle));

        return back()->with('status', 'Veicolo aggiornato.');
    }

    public function deadline(Request $request, Vehicle $fleetVehicle): RedirectResponse
    {
        $fleetVehicle->deadlines()->create($request->validate([
            'kind' => ['required', Rule::in(array_keys(Deadline::KINDS))],
            'due_on' => ['required', 'date'],
            'repeat_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]));

        return back()->with('status', 'Scadenza aggiunta.');
    }

    /** Segna la scadenza come fatta e, se si ripete, apre la successiva una volta sola. */
    public function done(Deadline $fleetDeadline): RedirectResponse
    {
        DB::transaction(function () use ($fleetDeadline): void {
            $locked = Deadline::query()->lockForUpdate()->findOrFail($fleetDeadline->id);
            if ($locked->done_on !== null) {
                return;
            }
            $locked->update(['done_on' => LocalDate::today()]);
            if ($locked->repeat_months !== null) {
                Deadline::query()->create([
                    'vehicle_id' => $locked->vehicle_id,
                    'kind' => $locked->kind,
                    'due_on' => $locked->due_on->copy()->addMonthsNoOverflow($locked->repeat_months),
                    'repeat_months' => $locked->repeat_months,
                ]);
            }
        });

        return back()->with('status', 'Scadenza chiusa.');
    }

    public function service(Request $request, Vehicle $fleetVehicle): RedirectResponse
    {
        $data = $request->validate([
            'performed_on' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ]);
        $fleetVehicle->services()->create([...$data, 'cost' => $data['cost'] ?? 0]);
        // Il contachilometri non torna indietro per un intervento registrato in ritardo.
        if (($data['odometer'] ?? 0) > $fleetVehicle->odometer) {
            $fleetVehicle->update(['odometer' => $data['odometer']]);
        }

        return back()->with('status', 'Intervento registrato.');
    }

    /** @return array<string, mixed> */
    private function vehicle(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['plate' => mb_strtoupper(preg_replace('/\s+/', '', (string) $request->input('plate')))]);

        return $request->validate([
            'plate' => ['required', 'string', 'max:20', Rule::unique('fleet_vehicles', 'plate')->ignore($vehicle?->id)],
            'model' => ['required', 'string', 'max:150'],
            'driver_id' => ['nullable', 'exists:users,id'],
            'fuel' => ['nullable', 'string', 'max:30'],
            'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
