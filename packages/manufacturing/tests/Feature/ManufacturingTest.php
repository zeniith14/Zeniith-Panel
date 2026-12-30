<?php

namespace Tests\Feature;

use App\Contracts\StockIssuer;
use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\Change;
use Modules\Manufacturing\Models\Production;
use Modules\Quality\Models\Check;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Support\StockLedger;
use Tests\TestCase;

class ManufacturingTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_consumes_components_after_steps_and_quality_checks(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $product = CatalogItem::factory()->create(['type' => 'product']);
        $part = CatalogItem::factory()->create(['type' => 'product']);
        $warehouse = Warehouse::query()->create(['name' => 'Principale di prova']);
        app(StockLedger::class)->record(['type' => 'in', 'catalog_item_id' => $part->id, 'warehouse_id' => $warehouse->id, 'quantity' => '10', 'unit_cost' => '3', 'reason' => 'Carico di prova'], $user);

        $this->actingAs($user)->post(route('manufacturing.boms.store'), ['catalog_item_id' => $product->id, 'quantity' => 1, 'lines' => [['catalog_item_id' => $product->id, 'quantity' => 1]]])->assertSessionHasErrors('lines');
        $this->post(route('manufacturing.boms.store'), ['catalog_item_id' => $product->id, 'quantity' => 1, 'operations' => 'Montaggio', 'lines' => [['catalog_item_id' => $part->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->post(route('quality.points.store'), ['name' => 'Collaudo', 'is_active' => 1]);
        $this->post(route('manufacturing.store'), ['bom_id' => Bom::query()->sole()->id, 'quantity' => '3'])->assertSessionHasNoErrors();
        $order = Production::query()->sole();
        $this->assertSame('6.0000', $order->lines()->sole()->quantity);

        $this->post(route('manufacturing.move', $order->id), ['action' => 'confirm'])->assertSessionHasNoErrors();
        $produce = ['action' => 'produce', 'warehouse_id' => $warehouse->id];
        $this->post(route('manufacturing.move', $order->id), $produce)->assertSessionHasErrors('action');
        $this->post(route('manufacturing.step', [$order->id, $order->steps()->sole()->id]));
        $this->post(route('manufacturing.move', $order->id), $produce)->assertSessionHasErrors('action');
        $this->post(route('quality.record', Check::query()->sole()->id), ['result' => 'pass']);
        $this->post(route('manufacturing.move', $order->id), $produce)->assertSessionHasNoErrors();
        $this->post(route('manufacturing.move', $order->id), $produce)->assertSessionHasErrors('action');

        $issuer = app(StockIssuer::class);
        $this->assertSame(6.0, (float) $issuer->unitCost($product->id));
        $this->get(route('manufacturing.show', $order->id))->assertOk()->assertSee('Prodotto');
    }

    public function test_an_approved_change_creates_a_new_bom_version_once(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        [$product, $part, $extra] = CatalogItem::factory()->count(3)->create(['type' => 'product'])->all();
        $this->actingAs($user)->post(route('manufacturing.boms.store'), ['catalog_item_id' => $product->id, 'quantity' => 1, 'lines' => [['catalog_item_id' => $part->id, 'quantity' => 2]]]);
        $old = Bom::query()->sole();
        $this->post(route('manufacturing.changes.store'), ['bom_id' => $old->id, 'title' => 'Aggiunta vite', 'component_id' => $extra->id, 'quantity' => '4'])->assertSessionHasNoErrors();
        $change = Change::query()->sole();
        $this->post(route('manufacturing.changes.decide', $change->id), ['status' => 'applied'])->assertSessionHasNoErrors();
        $this->post(route('manufacturing.changes.decide', $change->id), ['status' => 'applied'])->assertSessionHasErrors('status');
        $this->assertFalse($old->fresh()->is_active);
        $this->assertSame(2, Bom::query()->where('is_active', true)->sole()->lines()->count());
        $this->get(route('manufacturing.changes.index'))->assertOk()->assertSee('Aggiunta vite');
    }
}
