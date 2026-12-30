<?php

namespace Modules\Signatures\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Signatures\Models\SignatureRequest;
use Modules\Signatures\Models\SignatureSigner;

class SignatureInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public SignatureRequest $signatureRequest,
        public SignatureSigner $signer,
        public string $signingUrl,
        public bool $isReminder = false,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isReminder ? 'Sollecito firma: ' : 'Richiesta di firma: ';

        return new Envelope(
            subject: "{$prefix}{$this->signatureRequest->title} ({$this->signatureRequest->code})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'signatures::emails.invitation',
        );
    }
}
