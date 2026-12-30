<?php

namespace Modules\Billing\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use App\Support\LocalDate;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\InvoicePayment;

/** Fatture, note di credito e pagamenti nella scheda cliente. */
final class BillingCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'billing.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $invoices = Invoice::query()->where('customer_id', $customer->id);
        $overdue = (clone $invoices)
            ->where('document_type', Invoice::TYPE_INVOICE)
            ->where('status', 'unpaid')
            ->whereDate('due_date', '<', LocalDate::today())
            ->count();

        return [new CustomerCounter(
            label: 'Fatture',
            icon: 'credit-card',
            count: $invoices->count(),
            url: route('billing.invoices.index', ['customer_id' => $customer->id]),
            detail: match ($overdue) {
                0 => null,
                1 => '1 scaduta',
                default => "{$overdue} scadute",
            },
            alert: $overdue > 0,
            order: 50,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from Invoice::query()->where('customer_id', $customer->id)->with('creator:id,name')->latest('id')->limit($limit)->get()
            ->map(function (Invoice $invoice): CustomerEvent {
                $prefix = $invoice->status === 'draft'
                    ? ($invoice->isCreditNote() ? 'Bozza di nota di credito' : 'Bozza di fattura')
                    : $invoice->documentLabel();

                return new CustomerEvent(
                    key: "invoice-{$invoice->id}",
                    icon: 'credit-card',
                    title: trim("{$prefix} {$invoice->number}"),
                    at: $invoice->issued_at ?? $invoice->created_at,
                    text: $invoice->description.', '.self::euro($invoice->amount).($invoice->due_date ? ', scadenza '.$invoice->due_date->format('d/m/Y') : ''),
                    author: $invoice->creator?->name,
                    url: route('billing.invoices.show', $invoice),
                );
            });

        yield from InvoicePayment::query()
            ->whereHas('invoice', fn ($query) => $query->where('customer_id', $customer->id))
            ->with('invoice:id,number,document_type')->latest('id')->limit($limit)->get()
            ->map(fn (InvoicePayment $payment): CustomerEvent => new CustomerEvent(
                key: "invoice-payment-{$payment->id}",
                icon: 'credit-card',
                title: $payment->invoice->isCreditNote() ? 'Rimborso registrato' : 'Pagamento registrato',
                at: $payment->created_at,
                text: self::euro($payment->amount).(filled($payment->invoice->number) ? " per {$payment->invoice->documentLabel()} {$payment->invoice->number}" : ''),
                url: route('billing.invoices.show', $payment->invoice_id),
            ));
    }

    private static function euro(string|float $amount): string
    {
        return number_format((float) $amount, 2, ',', '.').' €';
    }
}
