<?php

namespace Modules\Shop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Shop\Models\Order;
use Modules\Shop\Models\Product;
use Modules\Shop\Support\Cart;

class StorefrontController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));

        return view('shop::store.index', [
            'products' => Product::query()->with('item.taxRate')->where('is_published', true)
                ->whereHas('item', fn ($query) => $query->where('is_active', true)->when($search !== '', fn ($match) => $match->whereLike('name', "%{$search}%")))
                ->latest()->orderByDesc('id')->paginate(12)->withQueryString(),
            'search' => $search,
            'count' => array_sum(array_column($this->cart->contents()['rows'], 'quantity')),
        ]);
    }

    public function cart(): View
    {
        return view('shop::store.cart', $this->cart->contents());
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['product_id' => ['required', Rule::exists('shop_products', 'id')->where('is_published', true)], 'quantity' => ['required', 'integer', 'min:0', 'max:999']]);
        $this->cart->set((int) $data['product_id'], (int) $data['quantity']);

        return back()->with('status', 'Carrello aggiornato.');
    }

    public function order(Request $request, SequenceGenerator $sequences): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:500'],
            'payment' => ['required', Rule::in(array_keys(Order::PAYMENTS))],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
        ], ['consent.accepted' => 'Serve il consenso per gestire l’ordine.']);
        ['rows' => $rows, 'total' => $total] = $this->cart->contents();
        if ($rows === []) {
            return back()->withErrors(['name' => 'Il carrello è vuoto.']);
        }

        $order = DB::transaction(fn (): Order => Order::query()->create([
            ...collect($data)->only('name', 'email', 'phone', 'address', 'payment')->all(),
            'number' => $sequences->next('shop_order'), 'status' => 'new', 'total' => $total,
            // Si salva ciò che il cliente ha visto: il catalogo può cambiare dopo.
            'lines' => array_map(fn (array $row): array => [
                'catalog_item_id' => $row['product']->catalog_item_id, 'description' => $row['product']->item->name, 'quantity' => $row['quantity'],
                'net_price' => (string) $row['product']->item->base_price, 'tax_rate_id' => $row['product']->item->tax_rate_id, 'amount' => $row['amount'],
            ], $rows),
        ]), 3);
        $this->cart->clear();

        return redirect()->route('store.cart')->with('status', "Ordine {$order->number} ricevuto. Ti contattiamo per confermarlo.");
    }
}
