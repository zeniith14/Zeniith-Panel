<?php

namespace Modules\Billing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

class InvoiceReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
        public BillingSetting $settings,
        public string $pdfBinary,
        public string $pdfFilename,
        public ?string $customMessage = null,
    ) {}

    public function envelope(): Envelope
    {
        $company = $this->settings->company_name ?: config('app.name');

        return new Envelope(
            subject: "Sollecito pagamento fattura {$this->invoice->number} — {$company}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'billing::emails.reminder',
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->pdfBinary, $this->pdfFilename)
                ->withMime('application/pdf'),
        ];
    }
}
