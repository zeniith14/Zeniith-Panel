<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Purchasing\Models\PurchaseRequest;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\Warehouse;
use Tests\TestCase;

class ReorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_items_below_the_minimum_become_requests_once(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $item = CatalogItem::factory()->create(['name' => 'Cavo di prova', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Sede']);
        StockLevel::query()->create(['warehouse_id' => $warehouse->id, 'catalog_item_id' => $item->id, 'quantity' => '2', 'min_quantity' => '0']);

        $this->actingAs($admin)->post(route('warehouse.items.minimum', $item), [
            'warehouse_id' => $warehouse->id, 'min_quantity' => '5', 'max_quantity' => '3',
        ])->assertSessionHasErrors('max_quantity');
        $this->post(route('warehouse.items.minimum', $item), [
            'warehouse_id' => $warehouse->id, 'min_quantity' => '5', 'max_quantity' => '20',
        ])->assertSessionHasNoErrors();

        $this->get(route('purchasing.reorder.index'))->assertOk()->assertSee('Cavo di prova')->assertSee('18');
        $this->post(route('purchasing.reorder.store'), ['items' => [$item->id]])->assertRedirect(route('purchasing.requests.index'));
        $this->assertSame('18.0000', bcadd((string) PurchaseRequest::query()->sole()->quantity, '0', 4));

        // La richiesta in attesa conta come merce in arrivo
        $this->post(route('purchasing.reorder.store'), ['items' => [$item->id]]);
        $this->assertSame(1, PurchaseRequest::query()->count());

        $plain = User::factory()->create();
        $plain->givePermissionTo('purchases.request');
        $this->actingAs($plain)->get(route('purchasing.reorder.index'))->assertForbidden();
    }
}
