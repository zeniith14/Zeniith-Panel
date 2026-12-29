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
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\StockMovement;
use Modules\Warehouse\Models\StockUnit;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Support\StockLedger;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['warehouse_id' => ['nullable', 'exists:warehouses,id'], 'low' => ['nullable', 'boolean']]);

        $levels = StockLevel::query()->with(['item', 'warehouse'])
            ->when($filters['warehouse_id'] ?? null, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->get()->sortBy(['item.name', 'warehouse.name']);
        $low = $levels->filter->isBelowMinimum();

        return view('warehouse::index', [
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
        ]);

        StockLevel::query()->updateOrCreate(
            ['warehouse_id' => $data['warehouse_id'], 'catalog_item_id' => $item->id],
            ['min_quantity' => $data['min_quantity']],
        );

        return back()->with('status', 'Scorta minima salvata.');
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
