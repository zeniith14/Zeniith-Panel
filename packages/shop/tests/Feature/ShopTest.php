<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Shop\Models\Order;
use Modules\Shop\Models\Product;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    public function test_prices_come_from_the_catalog_and_the_order_becomes_one_invoice(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $rate = TaxRate::query()->where('rate', 22)->first() ?? TaxRate::factory()->create(['rate' => 22]);
        $item = CatalogItem::factory()->create(['base_price' => '10', 'tax_rate_id' => $rate->id, 'name' => 'Cavo di prova']);
        $this->actingAs($user)->post(route('shop.products.store'), ['catalog_item_id' => $item->id])->assertSessionHasNoErrors();
        $product = Product::query()->sole();
        auth()->logout();

        $this->get(route('store.index'))->assertOk()->assertSee('Cavo di prova')->assertSee('12,20');
        $form = ['name' => 'Ivo Prova', 'email' => 'ivo@example.test', 'address' => 'Via Inventata 1', 'payment' => 'delivery', 'consent' => 1];
        $this->post(route('store.order'), $form)->assertSessionHasErrors('name');
        $this->post(route('store.update'), ['product_id' => $product->id, 'quantity' => 3]);
        $this->get(route('store.cart'))->assertSee('36,60');
        $this->post(route('store.order'), $form + ['total' => '0.01'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame('36.60', $order->total);

        $this->actingAs($user)->post(route('shop.orders.invoice', $order->id))->assertSessionHasNoErrors();
        $this->post(route('shop.orders.invoice', $order->id))->assertSessionHasErrors('invoice');
        $this->assertDatabaseHas('customers', ['email' => 'ivo@example.test']);
        $this->get(route('shop.index'))->assertOk()->assertSee($order->number);
    }
}
