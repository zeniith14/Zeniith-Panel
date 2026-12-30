<?php

namespace Modules\Helpdesk\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Modules\Helpdesk\Models\Attachment as TicketAttachment;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Support\Portal;

/** La risposta di un operatore, inviata al cliente. Le note interne non passano mai da qui. */
class TicketReplyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Message $message) {}

    public function envelope(): Envelope
    {
        $ticket = $this->message->ticket;
        $mailbox = $ticket->team?->mailbox;

        return new Envelope(
            // Le risposte tornano nella casella letta dal pannello, se c'è.
            replyTo: $mailbox?->is_active ? [new Address($mailbox->address, $ticket->team->name)] : [],
            subject: "[{$ticket->number}] {$ticket->title}",
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            messageId: $this->message->email_message_id,
            references: $this->message->ticket->messages()
                ->where('id', '<', $this->message->id)
                ->whereNotNull('email_message_id')
                ->orderBy('id')->pluck('email_message_id')->take(-10)->values()->all(),
        );
    }

    public function content(): Content
    {
        // "message" è un nome riservato nelle viste email.
        return new Content(view: 'helpdesk::emails.reply', with: [
            'reply' => $this->message,
            'ticket' => $this->message->ticket,
            'portalUrl' => Portal::allows($this->message->ticket) ? Portal::ticketUrl($this->message->ticket) : null,
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->message->attachments
            ->map(fn (TicketAttachment $file): Attachment => Attachment::fromStorageDisk('local', $file->path)->as($file->original_name))
            ->all();
    }
}
