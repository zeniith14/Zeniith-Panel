<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\Sales\LineBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Billing\Mail\InvoiceMail;
use Modules\Billing\Mail\InvoiceReminderMail;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;
use SimpleXMLElement;
use Tests\TestCase;

class BillingFullFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function createTaxRate(string $rate = '22.00', ?string $natura = null): TaxRate
    {
        return TaxRate::query()->create([
            'name' => $natura ? "Esente {$natura}" : "IVA {$rate}%",
            'rate' => $rate,
            'natura' => $natura,
            'esigibilita' => 'I',
            'is_default' => $rate === '22.00',
            'is_active' => true,
        ]);
    }

    private function seedBillingSettings(): BillingSetting
    {
        return BillingSetting::query()->create([
            'company_name' => 'Officina Digitale Aurora S.r.l.',
            'vat_number' => 'IT01234567890',
            'fiscal_code' => '01234567890',
            'tax_regime' => 'RF01',
            'address' => 'Via Roma 10',
            'postal_code' => '24100',
            'city' => 'Bergamo',
            'province' => 'BG',
            'country' => 'IT',
            'email' => 'amministrazione@aurora-test.example',
            'iban' => 'IT60X0542811101000000123456',
            'default_payment_terms_days' => 30,
            'default_payment_method' => 'MP05',
            'sdi_transmitter_country' => 'IT',
        ]);
    }

    private function createFiscalCustomer(): Customer
    {
        $customer = Customer::factory()->create([
            'name' => 'Cooperativa Colle Verde S.r.l.',
            'vat_number' => 'IT09988776655',
            'fiscal_code' => '09988776655',
            'sdi_code' => 'KRRH6B9',
            'email' => 'contabilita@colleverde.example',
        ]);

        CustomerSite::factory()->create([
            'customer_id' => $customer->id,
            'site_type' => 'legal',
            'address' => 'Via Garibaldi 5',
            'postal_code' => '20121',
            'city' => 'Milano',
            'province' => 'MI',
            'country' => 'IT',
        ]);

        return $customer;
    }

    public function test_draft_invoice_can_be_edited_with_installments_and_shown(): void
    {
        $this->createTaxRate('22.00');
        $admin = User::factory()->create(['role' => 'root']);
        $customer = $this->createFiscalCustomer();

        $this->actingAs($admin)->post(route('billing.invoices.store'), [
            'customer_id' => $customer->id,
            'description' => 'Fornitura router',
            'due_date' => '2026-07-31',
            'payment_method_code' => 'MP05',
            'lines' => [
                ['description' => 'Router aziendale', 'quantity' => '2', 'unit_price' => '100.00', 'discount_percent' => '0'],
            ],
        ])->assertRedirect(route('billing.invoices.index'));

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame('244.00', (string) $invoice->amount);

        $this->get(route('billing.invoices.edit', $invoice))->assertOk();
        $this->put(route('billing.invoices.update', $invoice), [
            'customer_id' => $customer->id,
            'description' => 'Fornitura router aggiornata',
            'due_date' => '2026-08-31',
            'payment_method_code' => 'MP12',
            'lines' => [
                ['description' => 'Router aziendale', 'quantity' => '3', 'unit_price' => '100.00', 'discount_percent' => '10'],
            ],
            'installments' => [
                ['due_date' => '2026-07-31', 'amount' => '164.70', 'note' => 'Prima rata'],
                ['due_date' => '2026-08-31', 'amount' => '164.70', 'note' => 'Saldo'],
            ],
        ])->assertRedirect(route('billing.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('329.40', (string) $invoice->amount);
        $this->assertSame(2, $invoice->installments()->count());

        $this->get(route('billing.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Fornitura router aggiornata')
            ->assertSee('Prima rata');
    }

    public function test_credit_note_handles_negative_amounts_and_offsets_open_invoice(): void
    {
        $this->seedBillingSettings();
        $this->travelTo('2026-06-15 10:00');
        $rate = $this->createTaxRate('22.00');
        $admin = User::factory()->create(['role' => 'root']);
        $customer = $this->createFiscalCustomer();

        $totals = app(LineBuilder::class)->build([
            ['description' => 'Servizio cloud annuale', 'quantity' => '1', 'unit_price' => '500.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
        ], $customer);

        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id,
            'document_type' => Invoice::TYPE_INVOICE,
            'description' => 'Canone annuale',
            'due_date' => '2026-07-15',
            'amount' => $totals->gross,
            'status' => 'draft',
        ]);
        $invoice->saveTotals($totals);
        $invoice->issue();

        $this->assertSame('610.00', (string) $invoice->amount);

        // Storno parziale con importo negativo esplicito e verifica compensazione
        $this->actingAs($admin)->post(route('billing.invoices.credit-note.store', $invoice), [
            'description' => 'Storno parziale canone',
            'issue_now' => true,
            'lines' => [
                ['description' => 'Storno 2 mesi', 'quantity' => '1', 'unit_price' => '-100.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
            ],
        ])->assertRedirect();

        $cn = Invoice::query()->where('document_type', Invoice::TYPE_CREDIT_NOTE)->sole();
        $this->assertSame('NC-2026/0001', $cn->number);
        $this->assertSame('-122.00', (string) $cn->amount);
        $this->assertSame('-100.00', (string) $cn->lines()->first()->net_total);
        $this->assertSame('-22.00', (string) $cn->taxSummaries()->first()->tax_total);
        $this->assertSame('paid', $cn->status);

        // Il saldo della fattura originale scende da 610 a 488
        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame('122.00', $invoice->creditedTotal());
        $this->assertSame('488.00', $invoice->balance());

        // Seconda nota di credito per il residuo chiude completamente la fattura originale
        $this->actingAs($admin)->post(route('billing.invoices.credit-note.store', $invoice), [
            'description' => 'Storno saldo residuo',
            'issue_now' => true,
            'lines' => [
                ['description' => 'Storno residuo', 'quantity' => '1', 'unit_price' => '400.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
            ],
        ])->assertRedirect();

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('0.00', $invoice->balance());
    }

    public function test_a_credit_note_keeps_the_sign_of_discount_and_deposit_lines(): void
    {
        $this->travelTo('2026-06-20 11:00');
        $rate = $this->createTaxRate('22.00');
        $this->seedBillingSettings();
        $admin = User::factory()->create(['role' => 'root']);
        $customer = $this->createFiscalCustomer();
        $lines = [
            ['description' => 'Fornitura', 'quantity' => '1', 'unit_price' => '500.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
            ['description' => 'Storno acconto', 'quantity' => '1', 'unit_price' => '-100.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
            ['description' => 'Traffico', 'quantity' => '1000', 'unit_price' => '0.01234', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
        ];
        $totals = app(LineBuilder::class)->build($lines, $customer);
        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id, 'document_type' => Invoice::TYPE_INVOICE, 'description' => 'Saldo',
            'due_date' => '2026-07-20', 'amount' => $totals->gross, 'status' => 'draft',
        ]);
        $invoice->saveTotals($totals);
        $invoice->issue();

        // Il modulo arriva precompilato coi segni della fattura
        $this->actingAs($admin)->post(route('billing.invoices.credit-note.store', $invoice), [
            'description' => 'Storno totale', 'issue_now' => true, 'lines' => $lines,
        ])->assertRedirect();

        $creditNote = Invoice::query()->where('document_type', Invoice::TYPE_CREDIT_NOTE)->sole();
        $this->assertSame(bcsub('0', (string) $invoice->amount, 2), (string) $creditNote->amount);

        $xml = new SimpleXMLElement((string) $this->get(route('billing.invoices.xml', $creditNote))->assertOk()->getContent());
        $rows = $xml->FatturaElettronicaBody->DatiBeniServizi->DettaglioLinee;
        $this->assertSame('500.00', (string) $rows[0]->PrezzoUnitario);
        $this->assertSame('-100.00', (string) $rows[1]->PrezzoUnitario);
        $this->assertSame('0.01234', (string) $rows[2]->PrezzoUnitario);
        $this->assertSame((string) $invoice->amount, (string) $xml->FatturaElettronicaBody->DatiGenerali->DatiGeneraliDocumento->ImportoTotaleDocumento);
    }

    public function test_pdf_and_fatturapa_xml_generation_for_invoice_and_credit_note(): void
    {
        $this->travelTo('2026-06-20 11:00');
        $rate = $this->createTaxRate('22.00');
        $this->seedBillingSettings();
        $admin = User::factory()->create(['role' => 'root']);
        $customer = $this->createFiscalCustomer();

        $totals = app(LineBuilder::class)->build([
            ['description' => 'Assistenza sistemistica', 'quantity' => '2', 'unit' => 'ore', 'unit_price' => '80.00', 'discount_percent' => '10', 'tax_rate_id' => $rate->id],
        ], $customer);

        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id,
            'document_type' => Invoice::TYPE_INVOICE,
            'description' => 'Intervento sistemistico giugno',
            'due_date' => '2026-07-20',
            'payment_method_code' => 'MP05',
            'amount' => $totals->gross,
            'status' => 'draft',
        ]);
        $invoice->saveTotals($totals);
        $invoice->issue();

        // PDF download
        $pdfResponse = $this->actingAs($admin)->get(route('billing.invoices.pdf', $invoice));
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());

        // XML FatturaPA download & validation
        $xmlResponse = $this->actingAs($admin)->get(route('billing.invoices.xml', $invoice));
        $xmlResponse->assertOk();
        $this->assertStringContainsString('application/xml', (string) $xmlResponse->headers->get('Content-Type'));

        $xml = new SimpleXMLElement((string) $xmlResponse->getContent());
        $this->assertSame('FPR12', (string) $xml['versione']);
        $this->assertSame('KRRH6B9', (string) $xml->FatturaElettronicaHeader->DatiTrasmissione->CodiceDestinatario);
        $this->assertSame('01234567890', (string) $xml->FatturaElettronicaHeader->CedentePrestatore->DatiAnagrafici->IdFiscaleIVA->IdCodice);
        $this->assertSame('TD01', (string) $xml->FatturaElettronicaBody->DatiGenerali->DatiGeneraliDocumento->TipoDocumento);
        $this->assertSame('FT-2026/0001', (string) $xml->FatturaElettronicaBody->DatiGenerali->DatiGeneraliDocumento->Numero);
        $this->assertSame('175.68', (string) $xml->FatturaElettronicaBody->DatiGenerali->DatiGeneraliDocumento->ImportoTotaleDocumento);
        $this->assertSame('144.00', (string) $xml->FatturaElettronicaBody->DatiBeniServizi->DatiRiepilogo->ImponibileImporto);
        $this->assertSame('31.68', (string) $xml->FatturaElettronicaBody->DatiBeniServizi->DatiRiepilogo->Imposta);

        $this->assertSame('generated', $invoice->fresh()->sdi_status);

        // Aggiornamento stato SDI
        $this->patch(route('billing.invoices.sdi-status', $invoice), ['sdi_status' => 'delivered'])
            ->assertRedirect();
        $this->assertSame('delivered', $invoice->fresh()->sdi_status);
    }

    public function test_sending_invoice_email_and_payment_reminder_with_permissions(): void
    {
        Mail::fake();
        $this->travelTo('2026-06-20 11:00');
        $rate = $this->createTaxRate('22.00');
        $this->seedBillingSettings();
        $customer = $this->createFiscalCustomer();

        $totals = app(LineBuilder::class)->build([
            ['description' => 'Licenza software', 'quantity' => '1', 'unit_price' => '100.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
        ], $customer);

        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id,
            'document_type' => Invoice::TYPE_INVOICE,
            'description' => 'Licenza annuale',
            'due_date' => '2026-06-01',
            'amount' => $totals->gross,
            'status' => 'draft',
        ]);
        $invoice->saveTotals($totals);
        $invoice->issue();

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('billing.view');
        $this->actingAs($viewer)->post(route('billing.invoices.send', $invoice), ['email' => 'contabilita@colleverde.example'])->assertForbidden();
        $this->actingAs($viewer)->get(route('billing.settings.edit'))->assertForbidden();

        $sender = User::factory()->create();
        $sender->givePermissionTo(['billing.view', 'billing.send']);

        $this->actingAs($sender)->post(route('billing.invoices.send', $invoice), [
            'email' => 'contabilita@colleverde.example',
            'attach_xml' => true,
        ])->assertRedirect();

        Mail::assertSent(InvoiceMail::class, function (InvoiceMail $mail): bool {
            return $mail->hasTo('contabilita@colleverde.example') && count($mail->attachments()) === 2;
        });
        $this->assertNotNull($invoice->fresh()->sent_at);

        $this->actingAs($sender)->post(route('billing.invoices.remind', $invoice), [
            'email' => 'contabilita@colleverde.example',
        ])->assertRedirect();

        Mail::assertSent(InvoiceReminderMail::class, fn (InvoiceReminderMail $mail): bool => $mail->hasTo('contabilita@colleverde.example'));
        $this->assertSame(1, $invoice->fresh()->reminder_count);
    }

    public function test_schedule_page_and_settings_and_document_link_target(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = $this->createFiscalCustomer();
        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'number' => 'FT-2026/0099',
            'amount' => 300,
            'due_date' => now()->subDays(40),
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin)->get(route('billing.schedule.index'))
            ->assertOk()
            ->assertSee('FT-2026/0099')
            ->assertSee('300,00');

        $this->actingAs($admin)->put(route('billing.settings.update'), [
            'company_name' => 'Nuova Azienda Test S.r.l.',
            'vat_number' => 'IT11223344556',
            'tax_regime' => 'RF01',
            'address' => 'Via Milano 1',
            'postal_code' => '20100',
            'city' => 'Milano',
            'province' => 'MI',
            'country' => 'IT',
            'default_payment_terms_days' => 60,
            'default_payment_method' => 'MP05',
            'sdi_transmitter_country' => 'IT',
        ])->assertRedirect(route('billing.settings.edit'));

        $this->assertDatabaseHas('billing_settings', ['company_name' => 'Nuova Azienda Test S.r.l.']);

        // Collegamento da Documenti del core alla fattura tramite DocumentLinkRegistry
        $document = Document::factory()->create(['customer_id' => $customer->id, 'title' => 'DDT consegna']);
        $this->actingAs($admin)->post(route('documents.links.store', $document), [
            'type' => 'invoice',
            'code' => 'FT-2026/0099',
        ])->assertRedirect();

        $this->assertDatabaseHas('document_links', [
            'document_id' => $document->id,
            'linkable_type' => 'invoice',
            'linkable_id' => $invoice->id,
        ]);

        $this->actingAs($admin)->get(route('billing.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('DDT consegna');
    }
}
