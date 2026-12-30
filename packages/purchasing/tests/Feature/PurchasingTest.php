<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Purchasing\Mail\PurchaseOrderMail;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\PurchaseRequest;
use Modules\Purchasing\Models\Supplier;
use Modules\Warehouse\Models\StockItemCost;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\Warehouse;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private CatalogItem $item;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'root']));
        $this->item = CatalogItem::factory()->create(['barcode' => '8001234567890']);
        $this->supplier = Supplier::factory()->create();
    }

    private function order(string $quantity, string $price, ?Warehouse $warehouse = null): PurchaseOrder
    {
        $this->post(route('purchasing.orders.store'), [
            'supplier_id' => $this->supplier->id,
            'lines' => [['catalog_item_id' => $this->item->id, 'quantity' => $quantity, 'unit_price' => $price]],
        ])->assertSessionHasNoErrors();

        return PurchaseOrder::query()->latest('id')->firstOrFail();
    }

    private function receive(PurchaseOrder $order, string $quantity, Warehouse $warehouse)
    {
        return $this->post(route('purchasing.orders.receive', $order), [
            'quantities' => [$order->lines()->sole()->id => $quantity],
            'received_on' => '2026-12-29',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function test_receiving_loads_the_warehouse_at_a_moving_average_cost(): void
    {
        $warehouse = Warehouse::factory()->create();
        $first = $this->order('10', '4');

        $this->receive($first, '10', $warehouse)->assertSessionHasErrors('receipt');
        $this->post(route('purchasing.orders.status', $first), ['status' => 'ordered']);
        $this->receive($first, '10', $warehouse)->assertSessionHasNoErrors();
        $this->receive($first, '1', $warehouse)->assertSessionHasErrors('receipt');
        $this->post(route('purchasing.orders.status', $first), ['status' => 'cancelled'])->assertSessionHasErrors('order');

        $second = $this->order('10', '8');
        $this->post(route('purchasing.orders.status', $second), ['status' => 'ordered']);
        $this->receive($second, '10', $warehouse)->assertSessionHasNoErrors();

        $this->assertSame(20.0, (float) StockLevel::query()->sole()->quantity);
        $this->assertSame('6.00000000', (string) StockItemCost::query()->sole()->average_cost);
        $this->get(route('warehouse.index'))->assertOk()->assertSee('120,00 €');
        $this->get(route('purchasing.orders.show', $second))->assertOk()->assertSee('BEM-000002');
        $this->get(route('purchasing.orders.index'))->assertOk()->assertSee('Ricevuto');
    }

    public function test_items_below_minimum_can_be_reordered_and_found_by_barcode(): void
    {
        $warehouse = Warehouse::factory()->create();
        StockLevel::query()->create(['warehouse_id' => $warehouse->id, 'catalog_item_id' => $this->item->id, 'min_quantity' => '5']);
        $this->order('1', '3.5');

        $this->get(route('purchasing.orders.create', ['shortages' => 1]))->assertOk()->assertViewHas('lines', fn (array $lines): bool => $lines[0]['quantity'] === '5' && $lines[0]['unit_price'] === '3.5');
        $this->get(route('warehouse.index', ['code' => '8001234567890']))->assertRedirect(route('warehouse.items.show', $this->item));
        $this->get(route('warehouse.index', ['code' => 'nessuno']))->assertSessionHasErrors('code');
    }

    public function test_viewing_does_not_allow_changing(): void
    {
        $order = $this->order('1', '1');
        Permission::findOrCreate('purchases.view', 'web');
        $this->actingAs(tap(User::factory()->create())->givePermissionTo('purchases.view'));

        $this->get(route('purchasing.orders.show', $order))->assertOk();
        $this->post(route('purchasing.orders.status', $order), ['status' => 'ordered'])->assertForbidden();
        $this->post(route('purchasing.orders.receive', $order), [])->assertForbidden();
        $this->delete(route('purchasing.suppliers.destroy', $this->supplier))->assertForbidden();
    }

    public function test_a_request_is_approved_into_a_draft_order(): void
    {
        Permission::findOrCreate('purchases.request', 'web');
        $technician = tap(User::factory()->create())->givePermissionTo('purchases.request');
        $admin = auth()->user();

        $this->actingAs($technician)->post(route('purchasing.requests.store'), ['catalog_item_id' => $this->item->id, 'quantity' => '3'])->assertSessionHasNoErrors();
        $row = PurchaseRequest::query()->sole();
        $this->get(route('purchasing.requests.index'))->assertOk()->assertSee($this->item->name);
        $this->get(route('purchasing.orders.index'))->assertForbidden();
        $this->post(route('purchasing.requests.decide'), ['requests' => [$row->id], 'decision' => 'reject'])->assertForbidden();

        $this->actingAs($admin);
        $approve = fn () => $this->post(route('purchasing.requests.decide'), ['requests' => [$row->id], 'decision' => 'approve', 'supplier_id' => $this->supplier->id]);
        $approve()->assertSessionHasNoErrors();
        $approve()->assertSessionHasErrors('requests');

        $order = PurchaseOrder::query()->sole();
        $this->assertSame(['draft', 'approved', $order->id], [$order->status, $row->refresh()->status, $row->purchase_order_id]);
    }

    public function test_a_confirmed_order_is_emailed_and_goods_can_go_back(): void
    {
        Mail::fake();
        $warehouse = Warehouse::factory()->create();
        $order = $this->order('10', '4');
        $send = fn () => $this->post(route('purchasing.orders.send', $order), ['to' => 'fornitore@example.test']);

        $send()->assertSessionHasErrors('order');
        $this->post(route('purchasing.orders.status', $order), ['status' => 'ordered']);
        $send()->assertSessionHasNoErrors();
        Mail::assertSent(PurchaseOrderMail::class, 1);
        $this->get(route('purchasing.orders.pdf', $order))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->receive($order, '10', $warehouse)->assertSessionHasNoErrors();
        $back = fn (string $quantity) => $this->post(route('purchasing.orders.return', $order), [
            'quantities' => [$order->lines()->sole()->id => $quantity], 'warehouse_id' => $warehouse->id, 'reason' => 'Difettosi',
        ]);
        $back('11')->assertSessionHasErrors('receipt');
        $back('3')->assertSessionHasNoErrors();

        $this->assertSame(7.0, (float) StockLevel::query()->sole()->quantity);
        $this->get(route('purchasing.orders.show', $order))->assertSee('Reso: Difettosi');
    }
}
