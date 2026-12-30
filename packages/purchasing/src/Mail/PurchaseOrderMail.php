<?php

namespace Modules\Purchasing\Mail;

use App\Contracts\CompanyProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Purchasing\Models\PurchaseOrder;

class PurchaseOrderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PurchaseOrder $order, private readonly string $pdf, public readonly ?string $note = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Ordine {$this->order->number} — ".app(CompanyProfile::class)->name());
    }

    public function content(): Content
    {
        return new Content(view: 'purchasing::email', with: ['company' => app(CompanyProfile::class)->name()]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, "{$this->order->number}.pdf")->withMime('application/pdf')];
    }
}
