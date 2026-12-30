<?php

namespace Modules\Billing\Support;

use App\Contracts\AccountingSource;
use Carbon\CarbonInterface;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoicePayment;

/** Fatture emesse e incassi, per la contabilità. */
final class BillingAccountingSource implements AccountingSource
{
    public function movements(CarbonInterface $from, CarbonInterface $to): array
    {
        $movements = [];

        $invoices = Invoice::query()->with(['customer:id,name', 'taxSummaries'])->whereNotNull('issued_at')->where('status', '!=', 'cancelled')
            ->whereDate('issued_at', '>=', $from)->whereDate('issued_at', '<=', $to)->orderBy('id')->get();
        foreach ($invoices as $invoice) {
            $tax = $invoice->taxSummaries->reduce(fn (string $sum, $row): string => bcadd($sum, (string) $row->tax_total, 2), '0');
            $movements[] = [
                'key' => "invoice:{$invoice->id}", 'type' => 'sale', 'date' => $invoice->issued_at->toDisplayTimezone(), 'reference' => (string) $invoice->number,
                'partner' => (string) $invoice->customer?->name, 'net' => bcsub((string) $invoice->amount, $tax, 2), 'tax' => $tax, 'gross' => (string) $invoice->amount,
            ];
        }

        $payments = InvoicePayment::query()->with('invoice.customer:id,name')->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)->orderBy('id')->get();
        foreach ($payments as $payment) {
            $movements[] = [
                'key' => "payment:{$payment->id}", 'type' => 'receipt', 'date' => $payment->paid_at, 'reference' => (string) $payment->invoice?->number,
                'partner' => (string) $payment->invoice?->customer?->name, 'net' => (string) $payment->amount, 'tax' => '0', 'gross' => (string) $payment->amount,
                'cash' => $payment->method === 'cash',
            ];
        }

        return $movements;
    }
}
