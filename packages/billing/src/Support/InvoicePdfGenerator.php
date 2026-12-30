<?php

namespace Modules\Billing\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

/** Genera il PDF A4 di una fattura o nota di credito. */
final class InvoicePdfGenerator
{
    public function output(Invoice $invoice): string
    {
        $invoice->loadMissing(['customer', 'lines', 'taxSummaries', 'payments', 'installments', 'creditForInvoice']);

        $snapshot = is_array($invoice->billing_snapshot) && $invoice->billing_snapshot !== []
            ? $invoice->billing_snapshot
            : Invoice::buildSnapshot($invoice->customer);

        return Pdf::loadView('billing::invoices.pdf', [
            'invoice' => $invoice,
            'settings' => BillingSetting::current(),
            'snapshot' => $snapshot,
            'schedule' => $invoice->installmentSchedule(),
        ])->setPaper('a4')->output();
    }

    public function filename(Invoice $invoice): string
    {
        $slug = $invoice->number !== null
            ? Str::slug($invoice->number, '_')
            : ($invoice->isCreditNote() ? "bozza_nc_{$invoice->id}" : "bozza_ft_{$invoice->id}");

        return "{$slug}.pdf";
    }
}
