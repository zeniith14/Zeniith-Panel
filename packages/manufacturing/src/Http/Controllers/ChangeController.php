<?php

namespace Modules\Manufacturing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\Change;

class ChangeController extends Controller
{
    public function index(): View
    {
        return view('manufacturing::changes', [
            'changes' => Change::query()->with('bom.item:id,name')->orderByRaw("status <> 'open'")->latest()->orderByDesc('id')->limit(100)->get(),
            'boms' => Bom::query()->with(['item:id,name', 'lines'])->where('is_active', true)->orderBy('id')->get(),
            'products' => CatalogItem::query()->where('type', 'product')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bom_id' => ['required', Rule::exists('manufacturing_boms', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'max:5000'],
            'component_id' => ['required', 'exists:catalog_items,id'],
            'quantity' => ['required', 'decimal:0,4', 'min:0', 'max:100000'],
        ]);
        $bom = Bom::query()->with('lines')->findOrFail($data['bom_id']);
        if ((int) $data['component_id'] === $bom->catalog_item_id) {
            return back()->withErrors(['component_id' => 'Il prodotto non può essere componente di se stesso.']);
        }
        // Quantità zero toglie il componente; un componente nuovo si aggiunge.
        $lines = $bom->lines->mapWithKeys(fn ($line) => [$line->catalog_item_id => (string) $line->quantity])->all();
        $lines[(int) $data['component_id']] = $data['quantity'];
        $lines = array_filter($lines, fn (string $quantity) => bccomp($quantity, '0', 4) > 0);
        if ($lines === []) {
            return back()->withErrors(['quantity' => 'La distinta resterebbe senza componenti.']);
        }
        Change::query()->create([
            'bom_id' => $bom->id, 'title' => $data['title'], 'reason' => $data['reason'] ?? null, 'operations' => $bom->operations,
            'lines' => collect($lines)->map(fn (string $quantity, int $id) => ['catalog_item_id' => $id, 'quantity' => $quantity])->values()->all(),
            'status' => 'open', 'requested_by_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Modifica proposta.');
    }

    public function decide(Request $request, Change $change): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['applied', 'refused'])]]);
        $problem = DB::transaction(function () use ($change, $data, $request): ?string {
            $locked = Change::query()->lockForUpdate()->findOrFail($change->id);
            if ($locked->status !== 'open') {
                return 'La modifica è già decisa.';
            }
            if ($data['status'] === 'applied') {
                $old = Bom::query()->lockForUpdate()->findOrFail($locked->bom_id);
                if (! $old->is_active) {
                    return 'Nel frattempo la distinta è cambiata: proponi di nuovo la modifica.';
                }
                $old->update(['is_active' => false]);
                $new = Bom::query()->create(['catalog_item_id' => $old->catalog_item_id, 'quantity' => $old->quantity, 'operations' => $locked->operations, 'is_active' => true]);
                foreach ($locked->lines as $line) {
                    $new->lines()->create($line);
                }
            }
            $locked->update(['status' => $data['status'], 'decided_by_id' => $request->user()->id, 'decided_at' => now()]);

            return null;
        });

        return $problem === null ? back()->with('status', 'Decisione registrata.') : back()->withErrors(['status' => $problem]);
    }
}
