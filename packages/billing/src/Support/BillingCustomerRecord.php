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

/** Fatture e pagamenti nella scheda cliente. */
final class BillingCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'billing.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $invoices = Invoice::query()->where('customer_id', $customer->id);
        $overdue = (clone $invoices)->where('status', 'unpaid')->whereDate('due_date', '<', LocalDate::today())->count();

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
        $url = route('billing.invoices.index', ['customer_id' => $customer->id]);

        yield from Invoice::query()->where('customer_id', $customer->id)->with('creator:id,name')->latest('id')->limit($limit)->get()
            ->map(fn (Invoice $invoice): CustomerEvent => new CustomerEvent(
                key: "invoice-{$invoice->id}",
                icon: 'credit-card',
                title: trim(($invoice->status === 'draft' ? 'Bozza di fattura' : 'Fattura')." {$invoice->number}"),
                at: $invoice->issued_at ?? $invoice->created_at,
                text: $invoice->description.', '.self::euro($invoice->amount).($invoice->due_date ? ', scadenza '.$invoice->due_date->format('d/m/Y') : ''),
                author: $invoice->creator?->name,
                url: $url,
            ));

        yield from InvoicePayment::query()
            ->whereHas('invoice', fn ($query) => $query->where('customer_id', $customer->id))
            ->with('invoice:id,number')->latest('id')->limit($limit)->get()
            ->map(fn (InvoicePayment $payment): CustomerEvent => new CustomerEvent(
                key: "invoice-payment-{$payment->id}",
                icon: 'credit-card',
                title: 'Pagamento registrato',
                at: $payment->created_at,
                text: self::euro($payment->amount).(filled($payment->invoice->number) ? " per la fattura {$payment->invoice->number}" : ''),
                url: $url,
            ));
    }

    private static function euro(string|float $amount): string
    {
        return number_format((float) $amount, 2, ',', '.').' €';
    }
}
