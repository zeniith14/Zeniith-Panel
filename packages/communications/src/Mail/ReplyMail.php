<?php

namespace Modules\Communications\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;
use Modules\Communications\Models\ConversationMessage;

class ReplyMail extends Mailable
{
    public function __construct(public readonly ConversationMessage $message) {}

    public function envelope(): Envelope
    {
        $subject = $this->message->conversation->subject;

        return new Envelope(subject: Str::startsWith(mb_strtolower($subject), 're:') ? $subject : "Re: {$subject}");
    }

    /** Il Message-ID è quello salvato: così la risposta del cliente torna qui. */
    public function headers(): Headers
    {
        $previous = $this->message->conversation->messages()->where('direction', 'inbound')->get()->last()?->getExternalId('comm-email');

        return new Headers(
            messageId: $this->message->getExternalId('comm-email'),
            references: $previous === null || str_starts_with($previous, 'sha256-') ? [] : [$previous],
            text: $previous === null || str_starts_with($previous, 'sha256-') ? [] : ['In-Reply-To' => "<{$previous}>"],
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: nl2br(e($this->message->body)));
    }
}
