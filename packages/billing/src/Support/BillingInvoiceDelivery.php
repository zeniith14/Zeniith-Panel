<?php

namespace Modules\Billing\Support;

use App\Contracts\InvoiceDelivery;
use App\Support\MailSetup;
use Illuminate\Support\Facades\Mail;
use Modules\Billing\Mail\InvoiceMail;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

final class BillingInvoiceDelivery implements InvoiceDelivery
{
    public function __construct(private readonly InvoicePdfGenerator $pdfs) {}

    public function sendToCustomer(int $invoiceId): ?string
    {
        $invoice = Invoice::query()->with('customer')->find($invoiceId);
        $email = $invoice?->customer?->email;

        if ($invoice === null || $invoice->issued_at === null || blank($email) || ! MailSetup::ready()) {
            return null;
        }

        Mail::to($email)->send(new InvoiceMail(
            invoice: $invoice,
            settings: BillingSetting::current(),
            pdfBinary: $this->pdfs->output($invoice),
            pdfFilename: $this->pdfs->filename($invoice),
        ));
        $invoice->update(['sent_at' => now(), 'sent_to' => $email]);

        return $email;
    }

    public function unpaid(array $invoiceIds): array
    {
        return Invoice::query()->whereKey($invoiceIds)->where('status', 'unpaid')->get()
            ->mapWithKeys(fn (Invoice $invoice): array => [$invoice->id => $invoice->isOverdue()])->all();
    }
}
