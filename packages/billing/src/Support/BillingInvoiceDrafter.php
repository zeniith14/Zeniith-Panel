<?php

namespace Modules\Billing\Support;

use App\Contracts\InvoiceDrafter;
use App\Models\Customer;
use App\Support\Sales\DocumentTotals;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

/** Le fatture che gli altri moduli chiedono di preparare. */
final class BillingInvoiceDrafter implements InvoiceDrafter
{
    public function draft(Customer $customer, string $description, DocumentTotals $totals, ?CarbonInterface $dueDate, bool $issue = false): int
    {
        return DB::transaction(function () use ($customer, $description, $totals, $dueDate, $issue): int {
            $invoice = Invoice::query()->create([
                'customer_id' => $customer->id,
                'description' => $description,
                'due_date' => $dueDate,
                'amount' => $totals->gross,
                'status' => 'draft',
            ]);
            $invoice->saveTotals($totals);

            // Senza i dati fiscali dell'azienda resta in bozza, come da pannello.
            if ($issue && BillingSetting::current()->missingForIssue() === []) {
                $invoice->issue();
            }

            return $invoice->id;
        });
    }

    public function label(int $invoiceId): ?string
    {
        $invoice = Invoice::query()->find($invoiceId);

        return $invoice === null ? null : ($invoice->number ?? 'Bozza di fattura');
    }
}
