<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;
use SimpleXMLElement;
use Tests\Concerns\ConfiguresCompany;
use Tests\TestCase;

class BillingLimitsTest extends TestCase
{
    use ConfiguresCompany, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-31 10:00');
        $this->configureCompany();
        $this->actingAs(User::factory()->create(['role' => 'root']));
    }

    /** Fattura da 100 € + IVA 22% per un cliente inventato con la sede scritta come fa il pannello. */
    private function draft(): Invoice
    {
        $customer = Customer::factory()->create(['vat_number' => '99900000001', 'fiscal_code' => null]);
        CustomerSite::factory()->for($customer)->create(['country' => 'Italia', 'address' => 'Via di Prova 2', 'city' => 'Borgo Esempio', 'postal_code' => '00000']);
        $rate = TaxRate::query()->where('rate', 22)->firstOrFail();

        $this->post(route('billing.invoices.store'), [
            'customer_id' => $customer->id, 'description' => 'Intervento',
            'lines' => [['description' => 'Manodopera', 'quantity' => '1', 'unit_price' => '100', 'tax_rate_id' => $rate->id]],
        ])->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    private function issued(): Invoice
    {
        $invoice = $this->draft();
        $this->post(route('billing.invoices.issue', $invoice))->assertSessionHasNoErrors();

        return $invoice->refresh();
    }

    public function test_the_xml_writes_two_letter_country_codes(): void
    {
        $xml = new SimpleXMLElement($this->get(route('billing.invoices.xml', $this->issued()))->assertOk()->getContent());

        $customer = $xml->FatturaElettronicaHeader->CessionarioCommittente;
        $this->assertSame('IT', (string) $customer->DatiAnagrafici->IdFiscaleIVA->IdPaese);
        $this->assertSame('IT', (string) $customer->Sede->Nazione);
    }

    public function test_nothing_is_issued_without_the_company_data(): void
    {
        $invoice = $this->draft();
        BillingSetting::query()->delete();

        $this->post(route('billing.invoices.issue', $invoice))->assertSessionHasErrors('issue');
        $this->assertSame('draft', $invoice->refresh()->status);
        $this->assertNull($invoice->number);
    }

    public function test_a_payment_cannot_exceed_what_is_still_due(): void
    {
        $invoice = $this->issued();
        $pay = fn (string $amount) => $this->post(route('billing.invoices.payments.store', $invoice), ['amount' => $amount, 'paid_at' => '2027-12-31']);

        $pay('122.01')->assertSessionHasErrors('amount');
        $pay('100')->assertSessionHasNoErrors();
        $pay('22.01')->assertSessionHasErrors('amount');
        $pay('22')->assertSessionHasNoErrors();

        $this->assertSame('paid', $invoice->refresh()->status);
    }

    public function test_credit_notes_cannot_exceed_the_invoice(): void
    {
        $invoice = $this->issued();
        $credit = fn (string $price) => $this->post(route('billing.invoices.credit-note.store', $invoice), [
            'description' => 'Storno', 'issue_now' => true,
            'lines' => [['description' => 'Storno', 'quantity' => '1', 'unit_price' => $price, 'tax_rate_id' => TaxRate::query()->where('rate', 22)->value('id')]],
        ]);

        $credit('101')->assertSessionHasErrors('lines');
        $credit('60')->assertSessionHasNoErrors();
        $credit('41')->assertSessionHasErrors('lines');
        $credit('40')->assertSessionHasNoErrors();

        $this->assertSame('0.00', $invoice->refresh()->balance());
    }

    public function test_email_is_not_reported_as_sent_when_mail_only_goes_to_the_log(): void
    {
        $invoice = $this->issued();
        config(['mail.default' => 'log']);
        Mail::fake();

        $this->post(route('billing.invoices.send', $invoice), ['email' => 'cliente@example.test'])->assertSessionHasErrors('email');

        Mail::assertNothingSent();
        $this->assertNull($invoice->refresh()->sent_at);
    }

    public function test_the_monthly_chart_has_six_different_months_on_the_31st(): void
    {
        app()->setLocale('en');

        $this->get(route('analytics.index'))->assertOk()
            ->assertSeeInOrder(['Jul 2027', 'Aug 2027', 'Sep 2027', 'Oct 2027', 'Nov 2027', 'Dec 2027']);
    }
}
