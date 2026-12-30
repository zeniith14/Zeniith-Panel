<?php

namespace Modules\Marketing\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class AutomationMail extends Mailable
{
    public function __construct(public string $mailSubject, public string $body, public string $unsubscribeUrl) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => "<{$this->unsubscribeUrl}>"]);
    }

    public function content(): Content
    {
        return new Content(view: 'marketing::emails.automation');
    }
}
