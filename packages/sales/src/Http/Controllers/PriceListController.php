<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Support\Sales\LineRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Sales\Http\Requests\PriceListRequest;
use Modules\Sales\Models\CustomerGroup;
use Modules\Sales\Models\PriceList;
use Modules\Sales\Models\PriceListItem;

class PriceListController extends Controller
{
    public function index(): View
    {
        return view('sales::price-lists.index', [
            'lists' => PriceList::query()->withCount('items')->orderByDesc('is_default')->orderBy('name')->get(),
            'groups' => CustomerGroup::query()->withCount('members')->orderBy('name')->get(),
        ]);
    }

    public function store(PriceListRequest $request): RedirectResponse
    {
        $list = $this->save(new PriceList, $request);

        return to_route('sales.price-lists.edit', $list)->with('status', 'Listino creato. Ora aggiungi le voci.');
    }

    public function edit(PriceList $priceList): View
    {
        return view('sales::price-lists.edit', [
            'list' => $priceList,
            'rows' => $priceList->items()->with('catalogItem')->get()->sortBy('catalogItem.name'),
            'catalog' => CatalogItem::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(PriceListRequest $request, PriceList $priceList): RedirectResponse
    {
        $this->save($priceList, $request);

        return back()->with('status', 'Listino salvato.');
    }

    public function destroy(PriceList $priceList): RedirectResponse
    {
        $priceList->delete();

        return to_route('sales.price-lists.index')->with('status', 'Listino eliminato.');
    }

    public function storeItem(Request $request, PriceList $priceList): RedirectResponse
    {
        $data = $request->validate([
            'catalog_item_id' => ['required', Rule::exists('catalog_items', 'id')],
            'price' => ['nullable', 'numeric', 'decimal:0,8', 'min:0', 'max:'.LineRules::MAX_PRICE],
            'discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ]);

        // Aggiungere di nuovo una voce ne aggiorna prezzo e sconto.
        $priceList->items()->updateOrCreate(
            ['catalog_item_id' => $data['catalog_item_id']],
            ['price' => $data['price'] ?? null, 'discount_percent' => $data['discount_percent'] ?? 0],
        );

        return back()->with('status', 'Voce salvata nel listino.');
    }

    public function destroyItem(PriceList $priceList, PriceListItem $item): RedirectResponse
    {
        $item->delete();

        return back()->with('status', 'Voce tolta dal listino.');
    }

    private function save(PriceList $list, PriceListRequest $request): PriceList
    {
        return DB::transaction(function () use ($list, $request): PriceList {
            $isDefault = $request->boolean('is_default');

            if ($isDefault) {
                PriceList::query()->whereKeyNot($list->id ?? 0)->update(['is_default' => false]);
            }

            $list->fill([...$request->validated(), 'is_default' => $isDefault, 'is_active' => $request->boolean('is_active')])->save();

            return $list;
        });
    }
}
