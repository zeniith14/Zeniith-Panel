<?php

namespace Modules\Shop\Support;

use Modules\Shop\Models\Product;

/** Il carrello sta nella sessione: solo id e quantità, i prezzi si rileggono sempre. */
final class Cart
{
    private const KEY = 'shop_cart';

    /** @return array{rows: list<array{product: Product, quantity: int, amount: string}>, total: string} */
    public function contents(): array
    {
        $quantities = (array) session(self::KEY, []);
        $products = Product::query()->with('item.taxRate')->whereIn('id', array_keys($quantities))->where('is_published', true)
            ->whereHas('item', fn ($query) => $query->where('is_active', true))->get();
        $rows = [];
        $total = '0.00';
        foreach ($products as $product) {
            $quantity = (int) $quantities[$product->id];
            $amount = bcmul($product->price(), (string) $quantity, 2);
            $rows[] = ['product' => $product, 'quantity' => $quantity, 'amount' => $amount];
            $total = bcadd($total, $amount, 2);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    public function set(int $productId, int $quantity): void
    {
        $cart = (array) session(self::KEY, []);
        if ($quantity > 0) {
            $cart[$productId] = min($quantity, 999);
        } else {
            unset($cart[$productId]);
        }
        session([self::KEY => array_slice($cart, 0, 50, true)]);
    }

    public function clear(): void
    {
        session()->forget(self::KEY);
    }
}
