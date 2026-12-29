<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_item_gets_a_sku_from_the_numbering_unless_written_by_hand(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $data = ['type' => 'product', 'name' => 'Router', 'unit' => 'pz', 'base_price' => '999999.99999999', 'tax_rate_id' => TaxRate::default()->id, 'is_active' => '1'];

        $this->post(route('catalog.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('catalog.store'), [...$data, 'sku' => 'RT-1'])->assertSessionHasNoErrors();
        $this->post(route('catalog.store'), [...$data, 'sku' => 'RT-1'])->assertSessionHasErrors('sku');
        $this->post(route('catalog.store'), [...$data, 'base_price' => '1000000'])->assertSessionHasErrors('base_price');

        $this->assertSame(['ART-00001', 'RT-1'], CatalogItem::query()->orderBy('id')->pluck('sku')->all());
        $this->assertSame('999999.99999999', CatalogItem::query()->first()->base_price);
        $this->get(route('catalog.index', ['search' => 'rout']))->assertOk()->assertSee('RT-1');
        $this->get(route('catalog.edit', CatalogItem::query()->first()))->assertOk();
    }

    public function test_a_zero_rate_needs_its_natura(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $data = ['name' => 'Fuori campo', 'rate' => '0', 'esigibilita' => 'I', 'is_active' => '1'];

        $this->post(route('settings.tax-rates.store'), $data)->assertSessionHasErrors('natura');
        $this->post(route('settings.tax-rates.store'), [...$data, 'natura' => 'N2.2', 'is_default' => '1'])->assertSessionHasNoErrors();

        $this->assertSame('Fuori campo', TaxRate::default()->name);
        $this->assertSame(1, TaxRate::query()->where('is_default', true)->count());
        $this->get(route('settings.tax-rates.index'))->assertOk()->assertSee('Fuori campo');
    }

    public function test_catalog_and_vat_rates_need_their_permissions(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('catalog.index'))->assertForbidden();
        $this->post(route('catalog.store'), [])->assertForbidden();
        $this->get(route('settings.tax-rates.index'))->assertForbidden();
    }

    public function test_the_fiscal_data_of_a_customer_are_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $customer = Customer::factory()->create();

        $this->put(route('clients.update', $customer), ['name' => $customer->name, 'fiscal_code' => 'RSSMRA80A01H501U', 'pec' => 'pec@example.test', 'sdi_code' => 'ABC1234'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['RSSMRA80A01H501U', 'ABC1234'], [$customer->refresh()->fiscal_code, $customer->sdi_code]);
        $this->get(route('clients.show', $customer))->assertSee('pec@example.test');
    }
}
