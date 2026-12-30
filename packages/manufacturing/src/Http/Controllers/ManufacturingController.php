<?php

namespace Modules\Manufacturing\Http\Controllers;

use App\Contracts\QualityGate;
use App\Contracts\StockIssuer;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\Production;
use Modules\Manufacturing\Support\Factory;

class ManufacturingController extends Controller
{
    public function __construct(private readonly Factory $factory) {}

    public function index(): View
    {
        return view('manufacturing::index', [
            'orders' => Production::query()->with('item:id,name')->latest()->orderByDesc('id')->paginate(25),
            'boms' => Bom::query()->with(['item:id,name', 'lines.item:id,name'])->orderByDesc('is_active')->orderBy('id')->get(),
            'products' => CatalogItem::query()->where('type', 'product')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Production $production): View
    {
        return view('manufacturing::show', [
            'order' => $production->load(['item:id,name', 'lines.item:id,name', 'steps']),
            'warehouses' => app()->bound(StockIssuer::class) ? app(StockIssuer::class)->warehouses() : [],
            'blocking' => app()->bound(QualityGate::class) ? app(QualityGate::class)->blocking($production->number) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bom_id' => ['required', Rule::exists('manufacturing_boms', 'id')->where('is_active', true)],
            'quantity' => ['required', 'decimal:0,4', 'gt:0', 'max:100000'],
            'planned_on' => ['nullable', 'date'],
        ]);
        $order = $this->factory->create(Bom::query()->with('lines')->findOrFail($data['bom_id']), $data['quantity'], $data['planned_on'] ?? null);

        return redirect()->route('manufacturing.show', $order->id)->with('status', "Ordine {$order->number} creato.");
    }

    public function move(Request $request, Production $production): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['confirm', 'produce', 'cancel'])],
            'warehouse_id' => ['nullable', 'integer', Rule::in(app()->bound(StockIssuer::class) ? array_keys(app(StockIssuer::class)->warehouses()) : [])],
        ]);

        try {
            match ($data['action']) {
                'confirm' => $this->factory->confirm($production),
                'cancel' => $this->factory->cancel($production),
                'produce' => $this->factory->produce($production, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null, $request->user()),
            };
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('status', 'Ordine aggiornato.');
    }

    public function step(Request $request, Production $production, int $step): RedirectResponse
    {
        abort_unless($production->status === 'confirmed', 422, 'L’ordine non è in lavorazione.');
        $production->steps()->whereNull('done_at')->findOrFail($step)->update(['done_at' => now(), 'done_by_id' => $request->user()->id]);

        return back()->with('status', 'Lavorazione completata.');
    }

    public function bom(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'catalog_item_id' => ['required', Rule::exists('catalog_items', 'id')->where('type', 'product')],
            'quantity' => ['required', 'decimal:0,4', 'gt:0', 'max:100000'],
            'operations' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array'],
            'lines.*.catalog_item_id' => ['nullable', 'exists:catalog_items,id'],
            'lines.*.quantity' => ['nullable', 'required_with:lines.*.catalog_item_id', 'decimal:0,4', 'gt:0', 'max:100000'],
        ]);
        $lines = collect($data['lines'])->filter(fn (array $line) => filled($line['catalog_item_id'] ?? null))->values();
        if ($lines->isEmpty()) {
            return back()->withInput()->withErrors(['lines' => 'Aggiungi almeno un componente.']);
        }
        if ($lines->contains(fn (array $line) => (int) $line['catalog_item_id'] === (int) $data['catalog_item_id'])) {
            return back()->withInput()->withErrors(['lines' => 'Il prodotto non può essere componente di se stesso.']);
        }
        if ($lines->pluck('catalog_item_id')->duplicates()->isNotEmpty()) {
            return back()->withInput()->withErrors(['lines' => 'Ogni componente va scritto una volta sola.']);
        }

        DB::transaction(function () use ($data, $lines): void {
            // Una distinta attiva per prodotto: la nuova sostituisce la precedente.
            Bom::query()->where('catalog_item_id', $data['catalog_item_id'])->update(['is_active' => false]);
            $bom = Bom::query()->create(['catalog_item_id' => $data['catalog_item_id'], 'quantity' => $data['quantity'], 'operations' => $data['operations'] ?? null, 'is_active' => true]);
            $lines->each(fn (array $line) => $bom->lines()->create($line));
        });

        return back()->with('status', 'Distinta salvata.');
    }
}
