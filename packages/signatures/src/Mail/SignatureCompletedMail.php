<?php

namespace Modules\Signatures\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Signatures\Models\SignatureRequest;

class SignatureCompletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SignatureRequest $signatureRequest,
        public string $certificatePdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Documento firmato: {$this->signatureRequest->title} ({$this->signatureRequest->code})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'signatures::emails.completed',
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->certificatePdf, "certificato_{$this->signatureRequest->code}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
