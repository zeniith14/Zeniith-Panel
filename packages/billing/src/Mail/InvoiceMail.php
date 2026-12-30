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

class InvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
        public BillingSetting $settings,
        public string $pdfBinary,
        public string $pdfFilename,
        public ?string $customMessage = null,
        public ?string $xmlContent = null,
        public ?string $xmlFilename = null,
    ) {}

    public function envelope(): Envelope
    {
        $company = $this->settings->company_name ?: config('app.name');

        return new Envelope(
            subject: "{$this->invoice->documentLabel()} {$this->invoice->number} — {$company}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'billing::emails.invoice',
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $attachments = [
            Attachment::fromData(fn (): string => $this->pdfBinary, $this->pdfFilename)
                ->withMime('application/pdf'),
        ];

        if ($this->xmlContent !== null && $this->xmlFilename !== null) {
            $attachments[] = Attachment::fromData(fn (): string => $this->xmlContent, $this->xmlFilename)
                ->withMime('application/xml');
        }

        return $attachments;
    }
}
