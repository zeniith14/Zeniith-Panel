<?php

namespace Modules\Billing\Database\Seeders;

use App\Models\Customer;
use App\Models\TaxRate;
use App\Support\Sales\LineBuilder;
use Illuminate\Database\Seeder;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

/** Dati dimostrativi inventati per il modulo Fatturazione. */
class BillingDemoSeeder extends Seeder
{
    public function run(): void
    {
        BillingSetting::query()->firstOrCreate([], [
            'company_name' => 'Soluzioni Digitali Valseriana S.r.l.',
            'vat_number' => 'IT09876543210',
            'fiscal_code' => '09876543210',
            'tax_regime' => 'RF01',
            'address' => 'Via delle Querce 42',
            'postal_code' => '24020',
            'city' => 'Nembro',
            'province' => 'BG',
            'country' => 'IT',
            'email' => 'amministrazione@esempio-valseriana.test',
            'pec' => 'valseriana@pec-esempio.test',
            'phone' => '+39 035 000000',
            'iban' => 'IT60X0542811101000000123456',
            'bank_name' => 'Banca Esempio S.p.A.',
            'default_payment_terms_days' => 30,
            'default_payment_method' => 'MP05',
        ]);

        $customer = Customer::query()->first();
        $rate = TaxRate::default();

        if ($customer === null || $rate === null || Invoice::query()->exists()) {
            return;
        }

        $builder = app(LineBuilder::class);
        $totals = $builder->build([
            ['description' => 'Canone gestione infrastruttura trimestre', 'quantity' => '3', 'unit' => 'mesi', 'unit_price' => '250.00', 'discount_percent' => '0', 'tax_rate_id' => $rate->id],
        ], $customer);

        $invoice = Invoice::query()->create([
            'customer_id' => $customer->id,
            'document_type' => Invoice::TYPE_INVOICE,
            'description' => 'Canone trimestrale servizi gestiti',
            'due_date' => now()->addDays(30),
            'payment_method_code' => 'MP05',
            'amount' => $totals->gross,
            'status' => 'draft',
        ]);
        $invoice->saveTotals($totals);
        $invoice->issue();
    }
}
