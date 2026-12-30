<?php

namespace Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssetProfile;
use App\Models\CatalogItem;
use App\Models\CustomerSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Warehouse\Http\Requests\MovementRequest;
use Modules\Warehouse\Models\StockItemCost;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\StockMovement;
use Modules\Warehouse\Models\StockUnit;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Support\StockLedger;

class WarehouseController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        // Un lettore di codici a barre scrive il codice e preme Invio.
        $code = trim((string) $request->query('code', ''));
        if ($code !== '') {
            $item = CatalogItem::query()->where('barcode', $code)->first() ?? CatalogItem::query()->where('sku', $code)->first();

            return $item === null
                ? to_route('warehouse.index')->withErrors(['code' => "Nessuna voce con il codice «{$code}»."])
                : to_route('warehouse.items.show', $item);
        }

        $filters = $request->validate(['warehouse_id' => ['nullable', 'exists:warehouses,id'], 'low' => ['nullable', 'boolean']]);

        $levels = StockLevel::query()->with(['item', 'warehouse'])
            ->when($filters['warehouse_id'] ?? null, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->get()->sortBy(['item.name', 'warehouse.name']);
        $low = $levels->filter->isBelowMinimum();

        // Valore delle scorte al costo medio; le voci senza costo si contano a parte.
        $costs = StockItemCost::query()->pluck('average_cost', 'catalog_item_id');
        $value = $levels->reduce(fn (string $sum, StockLevel $level): string => bcadd($sum, bcmul((string) $level->quantity, (string) ($costs[$level->catalog_item_id] ?? 0), 8), 8), '0');

        return view('warehouse::index', [
            'stockValue' => (float) $value,
            'withoutCost' => $levels->filter(fn (StockLevel $level): bool => ! isset($costs[$level->catalog_item_id]) && (float) $level->quantity > 0)->pluck('catalog_item_id')->unique()->count(),
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'levels' => ($filters['low'] ?? false) ? $low : $levels,
            'lowCount' => $low->count(),
            'filters' => $filters,
            'movements' => StockMovement::query()->with(['item', 'warehouse', 'toWarehouse', 'user', 'units'])->latest()->latest('id')->paginate(20),
            'products' => CatalogItem::query()->where('type', 'product')->where('is_active', true)->orderBy('name')->get(),
            'sites' => $request->user()->can('warehouse.move') ? CustomerSite::query()->with('customer')->orderBy('customer_id')->get() : collect(),
            'profiles' => AssetProfile::query()->orderBy('brand')->orderBy('model')->get(),
        ]);
    }

    public function move(MovementRequest $request, StockLedger $ledger): RedirectResponse
    {
        try {
            $movement = $ledger->record($request->validated(), $request->user());
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['quantity' => $exception->getMessage()])->withInput();
        }

        return back()->with('status', "Movimento {$movement->number} registrato.");
    }

    public function item(CatalogItem $item): View
    {
        return view('warehouse::item', [
            'item' => $item,
            'warehouses' => Warehouse::query()->orderBy('name')->get(),
            'levels' => StockLevel::query()->where('catalog_item_id', $item->id)->get()->keyBy('warehouse_id'),
            'units' => StockUnit::query()->where('catalog_item_id', $item->id)->with('warehouse')->orderBy('serial_number')->paginate(50),
        ]);
    }

    public function minimum(Request $request, CatalogItem $item): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'min_quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0,999999'],
            'max_quantity' => ['nullable', 'numeric', 'decimal:0,4', 'between:0,999999', 'gte:min_quantity'],
        ], ['max_quantity.gte' => 'La scorta massima non può essere più bassa della minima.']);

        StockLevel::query()->updateOrCreate(
            ['warehouse_id' => $data['warehouse_id'], 'catalog_item_id' => $item->id],
            ['min_quantity' => $data['min_quantity'], 'max_quantity' => $data['max_quantity'] ?? null],
        );

        return back()->with('status', 'Scorte salvate.');
    }

    public function storeWarehouse(Request $request): RedirectResponse
    {
        Warehouse::query()->create($this->warehouseData($request, null));

        return back()->with('status', 'Magazzino creato.');
    }

    public function updateWarehouse(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->warehouseData($request, $warehouse));

        return back()->with('status', 'Magazzino salvato.');
    }

    /** @return array<string, mixed> */
    private function warehouseData(Request $request, ?Warehouse $warehouse): array
    {
        $request->merge(['is_active' => $warehouse === null || $request->boolean('is_active')]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('warehouses', 'name')->ignore($warehouse?->id)],
            'location' => ['nullable', 'string', 'max:200'],
            'is_active' => ['boolean'],
        ]);
    }
}
