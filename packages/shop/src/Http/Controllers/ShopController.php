<?php

namespace Modules\Shop\Http\Controllers;

use App\Contracts\InvoiceDrafter;
use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\TaxRate;
use App\Support\Sales\LineCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Shop\Models\Order;
use Modules\Shop\Models\Product;

class ShopController extends Controller
{
    public function index(): View
    {
        return view('shop::index', [
            'orders' => Order::query()->latest()->orderByDesc('id')->paginate(25),
            'products' => Product::query()->with('item:id,name')->orderByDesc('id')->get(),
            'items' => CatalogItem::query()->where('is_active', true)->whereNotIn('id', Product::query()->select('catalog_item_id'))->orderBy('name')->get(['id', 'name']),
            'canDraft' => app()->bound(InvoiceDrafter::class),
        ]);
    }

    public function product(Request $request): RedirectResponse
    {
        $data = $request->validate(['catalog_item_id' => ['required', 'exists:catalog_items,id'], 'description' => ['nullable', 'string', 'max:3000']]);
        Product::query()->updateOrCreate(['catalog_item_id' => $data['catalog_item_id']], ['description' => $data['description'] ?? null, 'is_published' => true]);

        return back()->with('status', 'Articolo in vetrina.');
    }

    public function toggle(Product $shopProduct): RedirectResponse
    {
        $shopProduct->update(['is_published' => ! $shopProduct->is_published]);

        return back()->with('status', 'Vetrina aggiornata.');
    }

    public function status(Request $request, Order $shopOrder): RedirectResponse
    {
        $shopOrder->update($request->validate(['status' => ['required', Rule::in(array_keys(Order::STATUSES))]]));

        return back()->with('status', 'Ordine aggiornato.');
    }

    /** Trova il cliente dalla sua email o lo crea, e prepara la bozza di fattura una volta sola. */
    public function invoice(Order $shopOrder, LineCalculator $calculator): RedirectResponse
    {
        abort_unless(app()->bound(InvoiceDrafter::class), 404);
        $done = DB::transaction(function () use ($shopOrder, $calculator): bool {
            $order = Order::query()->lockForUpdate()->findOrFail($shopOrder->id);
            $drafter = app(InvoiceDrafter::class);
            if ($order->status === 'cancelled' || ($order->invoice_id !== null && $drafter->label($order->invoice_id) !== null)) {
                return false;
            }
            $customer = Customer::query()->where('email', $order->email)->first()
                ?? Customer::query()->create(['name' => $order->name, 'email' => $order->email, 'phone' => $order->phone]);
            $rates = TaxRate::query()->get()->keyBy('id');
            $default = $rates->firstWhere('is_default', true) ?? $rates->first();
            $totals = $calculator->calculate(array_map(function (array $line) use ($rates, $default): array {
                $rate = $rates->get($line['tax_rate_id']) ?? $default;

                return [
                    'catalog_item_id' => $line['catalog_item_id'], 'sku' => null, 'description' => $line['description'], 'unit' => null,
                    'quantity' => (string) $line['quantity'], 'unit_price' => $line['net_price'], 'discount_percent' => '0',
                    'tax_rate_id' => $rate->id, 'tax_rate' => (string) $rate->rate, 'tax_natura' => $rate->natura, 'tax_esigibilita' => $rate->esigibilita,
                ];
            }, $order->lines));
            $order->update(['invoice_id' => $drafter->draft($customer, "Ordine online {$order->number}", $totals, null)]);

            return true;
        }, 3);

        return $done ? back()->with('status', 'Bozza di fattura creata.') : back()->withErrors(['invoice' => 'La fattura esiste già o l’ordine è annullato.']);
    }
}
