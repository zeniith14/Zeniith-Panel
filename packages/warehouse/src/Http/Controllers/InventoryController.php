<?php

namespace Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Warehouse\Models\StockItemCost;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\StockUnit;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Support\StockLedger;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** La conta fisica di un magazzino e l'esportazione delle giacenze. */
class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('name')->get();
        $warehouse = $request->filled('warehouse_id')
            ? $warehouses->firstWhere('id', $request->integer('warehouse_id'))
            : $warehouses->first();

        return view('warehouse::inventory', [
            'warehouses' => $warehouses,
            'warehouse' => $warehouse,
            // Gli articoli con seriale si contano pezzo per pezzo dai movimenti.
            'products' => CatalogItem::query()->where('type', 'product')->where('is_active', true)
                ->whereNotIn('id', StockUnit::query()->select('catalog_item_id'))->orderBy('name')->get(['id', 'sku', 'name', 'barcode']),
            'levels' => StockLevel::query()->where('warehouse_id', $warehouse?->id)->pluck('quantity', 'catalog_item_id'),
        ]);
    }

    public function store(Request $request, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'counted' => ['required', 'array', 'max:5000'],
            'counted.*' => ['nullable', 'numeric', 'decimal:0,4', 'between:0,9999999'],
        ]);

        try {
            $changed = DB::transaction(function () use ($data, $ledger, $request): int {
                $changed = 0;
                $reason = 'Inventario del '.LocalDate::today()->format('d/m/Y');

                foreach ($data['counted'] as $itemId => $counted) {
                    // Un campo vuoto è un articolo non contato: resta com'è.
                    if ($counted === null) {
                        continue;
                    }
                    $current = StockLevel::query()->where('warehouse_id', $data['warehouse_id'])->where('catalog_item_id', $itemId)->lockForUpdate()->value('quantity');
                    $difference = bcsub((string) $counted, (string) ($current ?? '0'), 4);
                    if (bccomp($difference, '0', 4) === 0) {
                        continue;
                    }
                    $ledger->record(['type' => 'adjustment', 'catalog_item_id' => $itemId, 'warehouse_id' => $data['warehouse_id'], 'quantity' => $difference, 'reason' => $reason], $request->user());
                    $changed++;
                }

                return $changed;
            });
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['counted' => $exception->getMessage()])->withInput();
        }

        return to_route('warehouse.inventory', ['warehouse_id' => $data['warehouse_id']])
            ->with('status', $changed === 0 ? 'La conta coincide con le giacenze.' : "Rettifiche registrate: {$changed}.");
    }

    public function export(): StreamedResponse
    {
        $levels = StockLevel::query()->with(['item', 'warehouse'])->get()->sortBy(['item.name', 'warehouse.name']);
        $costs = StockItemCost::query()->pluck('average_cost', 'catalog_item_id');
        // Un testo che comincia così verrebbe eseguito come formula dal foglio di calcolo.
        $safe = fn (?string $text): string => preg_match('/^[=+\-@\t\r]/', (string) $text) ? "'".$text : (string) $text;
        $number = fn (string|float $value, int $decimals = 4): string => number_format((float) $value, $decimals, ',', '');

        return response()->streamDownload(function () use ($levels, $costs, $safe, $number): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Codice', 'Prodotto', 'Magazzino', 'Quantità', 'Scorta minima', 'Costo medio', 'Valore'], ';', '"', '');
            foreach ($levels as $level) {
                $cost = $costs[$level->catalog_item_id] ?? null;
                fputcsv($out, [
                    $safe($level->item->sku), $safe($level->item->name), $safe($level->warehouse->name),
                    $number($level->quantity), $number($level->min_quantity),
                    $cost === null ? '' : $number($cost), $cost === null ? '' : $number((float) $level->quantity * (float) $cost, 2),
                ], ';', '"', '');
            }
            fclose($out);
        }, 'giacenze-'.LocalDate::today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
