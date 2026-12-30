<?php

namespace Tests\Feature;

use App\Models\CatalogItem;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Pos\Models\Register;
use Modules\Pos\Models\Sale;
use Modules\Pos\Models\Session;
use Tests\TestCase;

class PosTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_session_table_order_payment_and_closing(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $rate = TaxRate::query()->where('rate', 22)->first() ?? TaxRate::factory()->create(['rate' => 22]);
        $item = CatalogItem::factory()->create(['type' => 'product', 'base_price' => '10', 'tax_rate_id' => $rate->id]);
        $this->actingAs($user)->post(route('pos.registers.store'), ['name' => 'Banco di prova', 'has_tables' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $register = Register::query()->sole();
        $this->post(route('pos.open', $register->id), ['opening_cash' => '50']);
        $this->post(route('pos.open', $register->id), ['opening_cash' => '50']);
        $session = Session::query()->sole();
        $lines = [['catalog_item_id' => $item->id, 'quantity' => '2']];

        $this->post(route('pos.sale', $session->id), ['action' => 'park', 'table' => '4', 'lines' => $lines])->assertSessionHasNoErrors();
        $this->get(route('pos.sell', [$session->id, 'table' => '4']))->assertOk()->assertSee('24.40');
        $this->post(route('pos.close', $session->id), ['counted_cash' => '50'])->assertSessionHasErrors('counted_cash');
        $this->post(route('pos.sale', $session->id), ['action' => 'pay', 'table' => '4', 'lines' => $lines, 'payment' => 'cash', 'received' => '10'])->assertSessionHasErrors('lines');
        $this->post(route('pos.sale', $session->id), ['action' => 'pay', 'table' => '4', 'lines' => $lines, 'payment' => 'cash', 'received' => '30'])->assertSessionHasNoErrors();

        $sale = Sale::query()->sole();
        $this->assertSame(['24.40', '4.40'], [$sale->total, $sale->tax_total]);
        $this->get(route('pos.receipt', $sale->id))->assertOk()->assertSee('Documento non fiscale')->assertSee('5,60');
        $this->post(route('pos.close', $session->id), ['counted_cash' => '74.40'])->assertSessionHasNoErrors();
        $this->assertSame('74.40', $session->fresh()->expected_cash);
        $this->post(route('pos.sale', $session->id), ['action' => 'pay', 'lines' => $lines, 'payment' => 'card'])->assertSessionHasErrors('lines');
    }
}
