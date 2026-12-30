<?php

namespace App\Http\Controllers;

use App\Enums\CatalogItemType;
use App\Http\Requests\CatalogItemRequest;
use App\Models\CatalogItem;
use App\Models\TaxRate;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CatalogItemController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', 'string']]);
        $search = trim($filters['search'] ?? '');
        $type = CatalogItemType::tryFrom($filters['type'] ?? '');

        return view('catalog.index', [
            'items' => CatalogItem::query()->with('taxRate')
                ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                    ->whereLike('name', "%{$search}%")->orWhereLike('sku', "%{$search}%")->orWhere('barcode', $search)))
                ->when($type, fn ($query) => $query->where('type', $type))
                ->orderBy('name')->paginate(25)->withQueryString(),
            'search' => $search,
            'type' => $type,
        ]);
    }

    public function create(): View
    {
        return $this->form(new CatalogItem(['type' => CatalogItemType::Product, 'unit' => 'pz', 'is_active' => true, 'tax_rate_id' => TaxRate::default()?->id]));
    }

    public function store(CatalogItemRequest $request): RedirectResponse
    {
        $item = CatalogItem::query()->create($request->itemData());

        return to_route('catalog.index')->with('status', "Voce {$item->sku} creata.");
    }

    public function edit(CatalogItem $item): View
    {
        return $this->form($item);
    }

    public function update(CatalogItemRequest $request, CatalogItem $item): RedirectResponse
    {
        $item->update($request->itemData());

        return to_route('catalog.index')->with('status', "Voce {$item->sku} salvata.");
    }

    public function destroy(CatalogItem $item): RedirectResponse
    {
        // Le righe dei documenti già creati tengono la loro copia dei dati; chi
        // invece dipende davvero dalla voce (es. il magazzino) la tiene nel database.
        try {
            DB::transaction(fn () => $item->delete());
        } catch (QueryException) {
            return back()->withErrors(['item' => "La voce {$item->sku} è in uso in un altro modulo: disattivala invece di eliminarla."]);
        }

        return to_route('catalog.index')->with('status', "Voce {$item->sku} eliminata.");
    }

    private function form(CatalogItem $item): View
    {
        return view('catalog.form', [
            'item' => $item,
            'types' => CatalogItemType::cases(),
            'taxRates' => TaxRate::query()->where('is_active', true)->orWhere('id', $item->tax_rate_id)->orderByDesc('rate')->get(),
        ]);
    }
}
