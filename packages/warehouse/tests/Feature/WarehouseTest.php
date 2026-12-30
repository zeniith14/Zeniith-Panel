<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetProfile;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\StockMovement;
use Modules\Warehouse\Models\StockUnit;
use Modules\Warehouse\Models\Warehouse;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $main;

    private Warehouse $van;

    private CatalogItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'root']));
        [$this->main, $this->van] = Warehouse::factory()->count(2)->create()->all();
        $this->item = CatalogItem::factory()->create(['type' => 'product']);
    }

    public function test_stock_follows_the_movements_and_never_goes_below_zero(): void
    {
        $this->move('in', ['quantity' => '10'])->assertSessionHasNoErrors();
        $this->move('transfer', ['quantity' => '4', 'to_warehouse_id' => $this->van->id])->assertSessionHasNoErrors();
        $this->move('out', ['quantity' => '7'])->assertSessionHasErrors('quantity');
        $this->move('adjustment', ['quantity' => '-1.5'])->assertSessionHasNoErrors();
        $this->move('out', ['quantity' => '-1'])->assertSessionHasErrors('quantity');

        $this->assertSame(['4.5000', '4.0000'], [$this->stock($this->main), $this->stock($this->van)]);
        $this->assertSame(['MOV-000001', 'MOV-000002', 'MOV-000003'], StockMovement::query()->orderBy('id')->pluck('number')->all());

        $this->post(route('warehouse.items.minimum', $this->item), ['warehouse_id' => $this->main->id, 'min_quantity' => '5'])->assertSessionHasNoErrors();
        $this->get(route('warehouse.index'))->assertOk()->assertSee('sotto la scorta minima');
        $this->get(route('warehouse.items.show', $this->item))->assertOk();
    }

    public function test_a_movement_cannot_be_changed(): void
    {
        $this->move('in', ['quantity' => '1']);

        $this->expectException(LogicException::class);
        StockMovement::query()->sole()->update(['quantity' => '5']);
    }

    public function test_a_serial_installed_at_a_site_becomes_an_asset_and_comes_back(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->create(['customer_id' => $customer->id]);
        $profile = AssetProfile::factory()->create();

        $this->move('in', ['serials' => "SN1;AA:BB:CC:00:11:22\nSN2"])->assertSessionHasNoErrors();
        $this->move('in', ['serials' => 'SN1'])->assertSessionHasErrors('quantity');
        $this->move('out', ['quantity' => '1'])->assertSessionHasErrors('quantity');
        $this->move('out', ['serials' => 'SN1', 'customer_site_id' => $site->id, 'asset_profile_id' => $profile->id])->assertSessionHasNoErrors();

        $asset = Asset::query()->where('serial_number', 'SN1')->sole();
        $this->assertSame(['deployed', 'AA:BB:CC:00:11:22'], [$asset->status, $asset->mac_address]);
        $this->assertSame($site->id, $asset->currentAssignment()->sole()->customer_site_id);
        $this->assertSame('1.0000', $this->stock($this->main));
        $this->get(route('clients.record.show', $customer))->assertSee('Materiale consegnato');

        $this->move('return', ['serials' => 'SN1'])->assertSessionHasNoErrors();

        $this->assertSame('in_stock', $asset->refresh()->status);
        $this->assertFalse($asset->currentAssignment()->exists());
        $this->assertSame(2, StockUnit::query()->where('status', 'in_stock')->count());
        $this->assertSame('2.0000', $this->stock($this->main));
    }

    public function test_a_failed_movement_leaves_nothing_behind(): void
    {
        $this->move('in', ['serials' => 'SN1']);
        $this->move('out', ['serials' => "SN1\nMANCA"])->assertSessionHasErrors('quantity');

        $this->assertSame('1.0000', $this->stock($this->main));
        $this->assertSame('in_stock', StockUnit::query()->sole()->status);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_only_products_move_and_a_stocked_item_cannot_be_deleted(): void
    {
        $service = CatalogItem::factory()->create(['type' => 'service']);
        $this->move('in', ['quantity' => '1', 'catalog_item_id' => $service->id])->assertSessionHasErrors('catalog_item_id');
        $this->move('in', ['quantity' => '1']);

        $this->delete(route('catalog.destroy', $this->item))->assertSessionHasErrors('item');
        $this->assertModelExists($this->item);
    }

    public function test_it_needs_permission(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('warehouse.index'))->assertForbidden();
        $this->move('in', ['quantity' => '1'])->assertForbidden();
    }

    /** @param array<string, mixed> $data */
    private function move(string $type, array $data)
    {
        return $this->post(route('warehouse.movements.store'), [
            'type' => $type, 'catalog_item_id' => $this->item->id, 'warehouse_id' => $this->main->id, 'reason' => 'Prova', ...$data,
        ]);
    }

    private function stock(Warehouse $warehouse): string
    {
        return (string) StockLevel::query()->where('warehouse_id', $warehouse->id)->where('catalog_item_id', $this->item->id)->sole()->quantity;
    }

    public function test_a_stock_count_adjusts_only_what_differs_and_the_stock_can_be_exported(): void
    {
        $this->move('in', ['quantity' => '10'])->assertSessionHasNoErrors();
        $other = CatalogItem::factory()->create(['type' => 'product', 'name' => '=Formula']);
        $count = fn (array $counted) => $this->post(route('warehouse.inventory.store'), ['warehouse_id' => $this->main->id, 'counted' => $counted]);

        $this->get(route('warehouse.inventory', ['warehouse_id' => $this->main->id]))->assertOk()->assertSee($this->item->sku);
        $count([$this->item->id => '8', $other->id => '2'])->assertSessionHas('status', 'Rettifiche registrate: 2.');
        $this->assertSame('8.0000', $this->stock($this->main));
        $count([$this->item->id => '8', $other->id => null])->assertSessionHas('status', 'La conta coincide con le giacenze.');

        $csv = $this->get(route('warehouse.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->item->sku, $csv);
        $this->assertStringContainsString("'=Formula", $csv);
    }
}
