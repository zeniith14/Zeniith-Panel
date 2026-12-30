<?php

namespace Tests\Feature;

use App\Mail\DocumentVersionMail;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Billing\Models\Invoice;
use Modules\Sales\Models\AcceptanceLink;
use Modules\Sales\Models\Delivery;
use Modules\Warehouse\Models\StockLevel;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Support\StockLedger;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    private CatalogItem $item;

    private Document $order;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->root = User::factory()->create(['role' => 'root']);
        $this->actingAs($this->root);
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->create(['customer_id' => $customer->id]);
        $this->item = CatalogItem::factory()->create(['type' => 'product', 'base_price' => '100']);

        $this->post(route('quotes.store', $customer), [
            'document_template_id' => DocumentTemplate::factory()->create(['body' => '<p>Ordine {{customer.name}}</p>'])->id,
            'customer_site_id' => $site->id,
            'document_type' => 'purchase_order',
            'lines' => [['catalog_item_id' => $this->item->id, 'quantity' => '10']],
        ])->assertSessionHasNoErrors();

        $this->order = Document::query()->where('type', 'purchase_order')->sole();
        $this->line = $this->order->latestVersion->lines()->sole()->id;
    }

    private function deliver(string $quantity, ?int $warehouse = null)
    {
        return $this->post(route('sales.orders.deliver', $this->order->id), [
            'quantities' => [$this->line => $quantity],
            'delivered_on' => '2026-12-29',
            'warehouse_id' => $warehouse,
        ]);
    }

    public function test_a_partial_delivery_takes_the_goods_out_of_the_warehouse(): void
    {
        $warehouse = Warehouse::factory()->create();
        app(StockLedger::class)->record(['type' => 'in', 'catalog_item_id' => $this->item->id, 'warehouse_id' => $warehouse->id, 'quantity' => '5', 'reason' => 'Carico di prova']);

        $this->deliver('4', $warehouse->id)->assertSessionHasNoErrors();
        $this->assertSame('1.0000', bcadd((string) StockLevel::query()->sole()->quantity, '0', 4));

        // La giacenza non basta: non resta né la consegna né il movimento.
        $this->deliver('3', $warehouse->id)->assertSessionHasErrors('delivery');
        $this->assertSame(1, Delivery::query()->count());

        $this->deliver('7')->assertSessionHasErrors('delivery');
        $this->get(route('sales.orders.show', $this->order->id))->assertOk()->assertSee(Delivery::query()->sole()->number);
    }

    public function test_the_delivered_part_is_invoiced_once_and_then_the_rest(): void
    {
        $invoice = fn (string $basis) => $this->post(route('sales.orders.invoice', $this->order->id), ['basis' => $basis]);

        $invoice('delivered')->assertSessionHasErrors('invoice');
        $this->deliver('4');
        $invoice('delivered')->assertSessionHasNoErrors();
        $invoice('delivered')->assertSessionHasErrors('invoice');
        $invoice('ordered')->assertSessionHasNoErrors();
        $invoice('ordered')->assertSessionHasErrors('invoice');

        $this->assertSame(['488.00', '732.00'], Invoice::query()->orderBy('id')->pluck('amount')->map(fn ($amount) => (string) $amount)->all());

        // Eliminata una bozza, le sue quantità tornano da fatturare.
        Invoice::query()->latest('id')->first()->delete();
        $invoice('ordered')->assertSessionHasNoErrors();
        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_the_list_filters_by_status_and_follows_visibility(): void
    {
        $this->get(route('sales.orders.index', ['status' => 'to_deliver']))->assertOk()->assertSee($this->order->number);
        $this->get(route('sales.orders.index', ['status' => 'done']))->assertOk()->assertDontSee($this->order->number);

        $this->deliver('10');
        $this->post(route('sales.orders.invoice', $this->order->id), ['basis' => 'ordered']);
        $this->get(route('sales.orders.index', ['status' => 'done']))->assertSee($this->order->number);
        $this->get(route('sales.orders.index', ['status' => 'to_invoice']))->assertDontSee($this->order->number);

        Permission::findOrCreate('sales_orders.view', 'web');
        $seller = tap(User::factory()->create())->givePermissionTo('sales_orders.view');
        $this->actingAs($seller);
        $this->get(route('sales.orders.index'))->assertOk()->assertDontSee($this->order->number);
        $this->get(route('sales.orders.show', $this->order->id))->assertNotFound();
        $this->deliver('1')->assertForbidden();
    }

    public function test_a_down_payment_is_taken_back_from_the_following_invoices(): void
    {
        $deposit = fn (string $percent) => $this->post(route('sales.orders.deposit', $this->order->id), ['percent' => $percent]);

        $deposit('30')->assertSessionHasNoErrors();
        $this->assertSame('366.00', (string) Invoice::query()->sole()->amount);
        $deposit('80')->assertSessionHasErrors('invoice');

        $this->deliver('2')->assertSessionHasNoErrors();
        $this->post(route('sales.orders.invoice', $this->order->id), ['basis' => 'delivered'])->assertSessionHasNoErrors();
        // 200 di merce meno 200 dei 300 di acconto.
        $this->assertSame('0.00', (string) Invoice::query()->latest('id')->first()->amount);

        $this->post(route('sales.orders.invoice', $this->order->id), ['basis' => 'ordered'])->assertSessionHasNoErrors();
        // Restano 800 di merce e 100 di acconto.
        $this->assertSame('854.00', (string) Invoice::query()->latest('id')->first()->amount);
        $this->assertSame('1220.00', number_format((float) Invoice::query()->sum('amount'), 2, '.', ''));

        $deposit('10')->assertSessionHasErrors('invoice');
    }

    public function test_a_delivery_has_its_transport_document(): void
    {
        $this->deliver('4')->assertSessionHasNoErrors();
        $delivery = Delivery::query()->sole();

        $this->get(route('sales.orders.deliveries.pdf', [$this->order->id, $delivery->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('sales.orders.deliveries.pdf', [$this->order->id, $delivery->id + 1]))->assertNotFound();
    }

    public function test_a_quote_goes_to_the_customer_with_the_link_to_answer(): void
    {
        Mail::fake();
        $this->order->update(['type' => 'quote']);
        $version = $this->order->latestVersion;

        $this->post(route('sales.links.send', $version), ['to' => 'cliente@example.test', 'days' => 30])->assertSessionHasNoErrors();
        $this->post(route('sales.links.send', $version), ['to' => 'cliente@example.test', 'days' => 30])->assertSessionHasNoErrors();

        Mail::assertSent(DocumentVersionMail::class, fn (DocumentVersionMail $mail): bool => str_contains((string) $mail->actionUrl, '/accept/'));
        $this->assertSame(1, AcceptanceLink::query()->whereNull('revoked_at')->count());
    }
}
