<?php

namespace Tests\Feature;

use App\Contracts\PriceResolver;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Billing\Models\Invoice;
use Modules\Sales\Models\AcceptanceLink;
use Modules\Sales\Models\CustomerGroup;
use Modules\Sales\Models\CustomerSalesSetting;
use Modules\Sales\Models\PriceList;
use Tests\TestCase;

class SalesTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    private Customer $customer;

    private CustomerSite $site;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->root = User::factory()->create(['role' => 'root']);
        $this->customer = Customer::factory()->create();
        $this->site = CustomerSite::factory()->create(['customer_id' => $this->customer->id]);
        $this->actingAs($this->root);
    }

    public function test_the_price_comes_from_the_customer_list_then_group_then_default_then_base(): void
    {
        $item = CatalogItem::factory()->create(['base_price' => '100']);
        $price = fn (): string => app(PriceResolver::class)->resolve($item, $this->customer)['unit_price'];
        $list = function (string $price, array $attributes = []) use ($item): PriceList {
            $list = PriceList::factory()->create($attributes);
            $list->items()->create(['catalog_item_id' => $item->id, 'price' => $price]);

            return $list;
        };
        $this->assertSame('100.00000000', $price());

        $list('90', ['is_default' => true]);
        $this->assertSame('90.00000000', $price());

        $group = CustomerGroup::query()->create(['name' => 'Rivenditori', 'price_list_id' => $list('80')->id]);
        CustomerSalesSetting::query()->create(['customer_id' => $this->customer->id, 'customer_group_id' => $group->id]);
        $this->assertSame('80.00000000', $price());

        $own = $list('70', ['valid_to' => LocalDate::today()->subDay()]);
        CustomerSalesSetting::query()->update(['price_list_id' => $own->id]);
        $this->assertSame('80.00000000', $price(), 'un listino scaduto non vale');

        $own->update(['valid_to' => LocalDate::today()]);
        $this->assertSame('70.00000000', $price());
    }

    public function test_price_list_pages_and_the_customer_form_work(): void
    {
        $item = CatalogItem::factory()->create();
        $this->post(route('sales.price-lists.store'), ['name' => 'Base', 'is_active' => '1', 'is_default' => '1'])->assertSessionHasNoErrors();
        $list = PriceList::query()->sole();
        $this->post(route('sales.price-lists.items.store', $list), ['catalog_item_id' => $item->id, 'discount_percent' => '15'])->assertSessionHasNoErrors();
        $this->post(route('sales.groups.store'), ['name' => 'Scuole', 'price_list_id' => $list->id])->assertSessionHasNoErrors();

        $this->get(route('sales.price-lists.index'))->assertOk()->assertSee('Scuole');
        $this->get(route('sales.price-lists.edit', $list))->assertOk()->assertSee($item->sku);
        $this->get(route('clients.edit', $this->customer))->assertOk()->assertSee('Listino del cliente');

        $this->put(route('clients.update', $this->customer), ['name' => 'X', 'customer_group_id' => CustomerGroup::query()->value('id')])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customer_sales_settings', ['customer_id' => $this->customer->id]);
    }

    public function test_quote_lines_are_a_copy_that_later_catalog_changes_do_not_touch(): void
    {
        $item = CatalogItem::factory()->create(['name' => 'Telecamera', 'base_price' => '50']);
        $quote = $this->quote([['catalog_item_id' => $item->id, 'quantity' => '2']]);

        $item->update(['name' => 'Altro', 'base_price' => '999']);
        $version = $quote->latestVersion;

        $this->assertSame(['Telecamera', '50.00000000', '100.00'], [$version->lines[0]->description, $version->lines[0]->unit_price, $version->lines[0]->net_total]);
        $this->assertSame('122.00', $version->storedTotals()->gross);
        $this->assertSame($this->customer->name, $version->billing_snapshot['name']);
        $this->get(route('quotes.index', $this->customer))->assertOk()->assertSee('Link di accettazione')->assertSee('Converti in ordine');
    }

    public function test_a_quote_becomes_one_order_only_with_the_same_lines(): void
    {
        $quote = $this->quote([['description' => 'Posa', 'quantity' => '1', 'unit_price' => '40']]);

        $this->post(route('quotes.order', [$this->customer, $quote]))->assertSessionHasNoErrors();
        $this->post(route('quotes.order', [$this->customer, $quote]))->assertSessionHasNoErrors();

        $order = Document::query()->where('type', 'purchase_order')->sole();
        $this->assertSame($quote->id, $order->source_document_id);
        $this->assertStringStartsWith('ORD-', $order->number);
        $this->assertSame('48.80', $order->latestVersion->storedTotals()->gross);
    }

    public function test_opening_the_link_changes_nothing_and_only_one_answer_is_recorded(): void
    {
        $quote = $this->quote([['description' => 'Posa', 'quantity' => '1', 'unit_price' => '40']]);
        $first = $this->link($quote);
        $second = $this->link($quote);
        $this->assertDatabaseMissing('acceptance_links', ['token_hash' => basename($first)]);
        auth()->logout();

        $this->get($first)->assertOk()->assertSee($quote->number)->assertSee('Accetto');
        $this->get($first.'/pdf')->assertOk();
        $this->assertSame(0, AcceptanceLink::query()->whereNotNull('decided_at')->count());

        $answer = ['decision' => 'accepted', 'name' => 'Mario Rossi', 'email' => 'mario@example.test', 'confirm' => '1'];
        $this->post($first, [...$answer, 'confirm' => null])->assertSessionHasErrors('confirm');
        $this->post($first, $answer)->assertSessionHasNoErrors();
        $this->post($first, [...$answer, 'decision' => 'rejected'])->assertSessionHasErrors('decision');
        $this->post($second, $answer)->assertSessionHasErrors('decision');

        $link = AcceptanceLink::query()->whereNotNull('decided_at')->sole();
        $this->assertSame(['accepted', 'Mario Rossi', $quote->latestVersion->checksum], [$link->decision, $link->signer_name, $link->pdf_sha256]);
        $this->assertSame(1, $this->customer->activities()->count());
        $this->actingAs($this->root)->get(route('clients.record.show', $this->customer))->assertSee('Preventivo accettato online');
    }

    public function test_an_expired_revoked_superseded_or_wrong_link_is_not_found(): void
    {
        $quote = $this->quote([]);
        [$revoked, $expired, $superseded] = [$this->link($quote), $this->link($quote), $this->link($quote)];
        $records = AcceptanceLink::query()->orderBy('id')->get();

        $this->delete(route('sales.links.destroy', $records[0]))->assertRedirect();
        $records[1]->update(['expires_at' => now()->subMinute()]);
        $this->get($revoked)->assertNotFound();
        $this->get($expired)->assertNotFound();
        $this->get($superseded)->assertOk();

        $this->put(route('quotes.number.update', [$this->customer, $quote]), ['number' => 'X-1']);
        $quote->latestVersion->update(['status' => 'voided']);
        $this->get($superseded)->assertNotFound();
        $this->get(url('/accept/sbagliato'))->assertNotFound();
    }

    public function test_an_answer_is_refused_if_the_pdf_was_altered(): void
    {
        $quote = $this->quote([]);
        $url = $this->link($quote);
        Storage::disk('local')->put($quote->latestVersion->path, 'altro');

        $this->post($url, ['decision' => 'accepted', 'name' => 'A', 'email' => 'a@example.test', 'confirm' => '1'])->assertSessionHasErrors('decision');

        $this->assertDatabaseHas('acceptance_links', ['decided_at' => null]);
    }

    public function test_links_and_lists_need_their_permissions(): void
    {
        $quote = $this->quote([]);
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->post(route('sales.links.store', $quote->latestVersion), ['days' => 30])->assertForbidden();
        $this->get(route('sales.price-lists.index'))->assertForbidden();
        $this->post(route('quotes.order', [$this->customer, $quote]))->assertForbidden();
    }

    public function test_an_issued_invoice_locks_its_lines_and_keeps_the_customer_data(): void
    {
        $this->post(route('billing.invoices.store'), [
            'customer_id' => $this->customer->id,
            'description' => 'Fornitura',
            'lines' => [['description' => 'Cavo', 'quantity' => '10', 'unit_price' => '1.5']],
        ])->assertSessionHasNoErrors();
        $invoice = Invoice::query()->sole();
        $invoice->issue();

        $this->assertSame(['18.30', false], [$invoice->amount, $invoice->legacy_unsplit]);
        $this->assertSame($this->customer->name, $invoice->billing_snapshot['name']);
        $this->expectException(\LogicException::class);
        $invoice->saveTotals($invoice->storedTotals());
    }

    /** @param list<array<string, mixed>> $lines */
    private function quote(array $lines): Document
    {
        $template = DocumentTemplate::query()->where('contract_type', 'quote')->first()
            ?? DocumentTemplate::factory()->create(['body' => '<p>Preventivo {{customer.name}}</p>']);

        $this->post(route('quotes.store', $this->customer), [
            'customer_site_id' => $this->site->id,
            'document_template_id' => $template->id,
            'manual' => ['offer.name' => 'Prova', 'offer.price' => '10', 'offer.description' => 'Prova'],
            'lines' => $lines,
        ])->assertSessionHasNoErrors();

        return Document::query()->where('type', 'quote')->latest('id')->firstOrFail();
    }

    private function link(Document $quote): string
    {
        $url = $this->post(route('sales.links.store', $quote->latestVersion), ['days' => 30])->assertSessionHasNoErrors()->getSession()->get('acceptance_url');

        return (string) $url;
    }
}
