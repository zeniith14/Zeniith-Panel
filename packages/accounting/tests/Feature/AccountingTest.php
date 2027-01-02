<?php

namespace Tests\Feature;

use App\Contracts\InvoiceDrafter;
use App\Models\Customer;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\LocalDate;
use App\Support\Sales\LineCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\Bill;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Support\Ledger;
use Tests\Concerns\ConfiguresCompany;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use ConfiguresCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCompany();
    }

    public function test_double_entry_is_balanced_immutable_and_reversible(): void
    {
        $this->travelTo('2026-06-30 10:00 UTC');
        $user = User::factory()->create(['role' => 'root']);
        $bank = Account::query()->where('role', 'bank')->value('id');
        $capital = Account::query()->where('code', '3000')->value('id');
        $entry = fn (string $debit, string $credit, string $date = '2026-06-10') => $this->actingAs($user)->post(route('accounting.store'), [
            'journal' => 'misc', 'entry_date' => $date, 'description' => 'Versamento di prova',
            'lines' => [['account_id' => $bank, 'debit' => $debit], ['account_id' => $capital, 'credit' => $credit]],
        ]);

        $entry('100', '90')->assertSessionHasErrors('lines');
        $entry('100', '100')->assertSessionHasNoErrors();
        $posted = Entry::query()->sole();
        $this->assertThrows(fn () => $posted->update(['description' => 'x']), LogicException::class);

        $this->post(route('accounting.reverse', $posted->id), ['entry_date' => '2026-06-11'])->assertSessionHasNoErrors();
        $this->post(route('accounting.reverse', $posted->id), ['entry_date' => '2026-06-11'])->assertSessionHasErrors('lines');
        $this->assertSame('0.00', app(Ledger::class)->balances(null, '2026-06-30')->firstWhere('account.id', $bank)['balance']);

        $this->post(route('accounting.lock'), ['locked_until' => '2026-06-15'])->assertSessionHasNoErrors();
        $entry('10', '10', '2026-06-15')->assertSessionHasErrors('lines');
        $entry('10', '10', '2026-06-16')->assertSessionHasNoErrors();
    }

    public function test_sales_are_imported_once_and_purchases_reach_the_reports(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $rate = TaxRate::query()->where('rate', 22)->first() ?? TaxRate::factory()->create(['rate' => 22]);
        $totals = app(LineCalculator::class)->calculate([[
            'catalog_item_id' => null, 'sku' => null, 'description' => 'Servizio di prova', 'unit' => null, 'quantity' => '1', 'unit_price' => '100', 'discount_percent' => '0',
            'tax_rate_id' => $rate->id, 'tax_rate' => '22', 'tax_natura' => null, 'tax_esigibilita' => 'I',
        ]]);
        app(InvoiceDrafter::class)->draft($customer, 'Fattura di prova', $totals, null, true);
        $today = LocalDate::today()->toDateString();

        $this->actingAs($user)->post(route('accounting.import'), ['from' => '2000-01-01', 'to' => '2100-01-01'])->assertSessionHasNoErrors();
        $this->post(route('accounting.import'), ['from' => '2000-01-01', 'to' => '2100-01-01']);
        $this->assertSame(1, Entry::query()->where('journal', 'sales')->count());

        $expense = Account::query()->where('code', '5100')->value('id');
        $bill = ['supplier' => 'Fornitore di prova', 'number' => 'A1', 'bill_date' => $today, 'net' => '50', 'tax' => '11', 'account_id' => $expense];
        $this->post(route('accounting.bills.store'), $bill)->assertSessionHasNoErrors();
        $this->post(route('accounting.bills.store'), $bill)->assertSessionHasErrors('number');
        $saved = Bill::query()->sole();
        $this->post(route('accounting.bills.pay', $saved->id), ['entry_date' => $today, 'method' => 'bank'])->assertSessionHasNoErrors();
        $this->post(route('accounting.bills.pay', $saved->id), ['entry_date' => $today, 'method' => 'bank'])->assertSessionHasErrors('entry_date');
        $this->post(route('accounting.reverse', $saved->entry_id), ['entry_date' => $today])->assertSessionHasErrors('lines');

        $this->get(route('accounting.reports'))->assertOk()->assertSee('Da versare')->assertSee('11,00')->assertSee('Utile');
        $this->get(route('accounting.ledger', $expense))->assertOk()->assertSee('50,00');
        $this->get(route('accounting.index'))->assertOk();
        $this->get(route('accounting.bills', ['paid' => 1]))->assertSee('Fornitore di prova');
        $this->get(route('accounting.accounts'))->assertOk();
        $this->assertStringContainsString('Fornitore di prova', $this->get(route('accounting.export'))->streamedContent());

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('accounting.view');
        $this->actingAs($viewer)->post(route('accounting.import'), [])->assertForbidden();
    }
}
