<?php

namespace App\Mail;

use App\Contracts\CompanyProfile;
use App\Models\DocumentVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Invio di un documento (contratto/preventivo/...) al cliente, come nel
 * vecchio DocumentEmailService: il PDF della versione corrente in allegato,
 * un breve corpo email, niente di più.
 */
class DocumentVersionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly DocumentVersion $version,
        public readonly ?string $note = null,
        public readonly ?string $actionUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        $document = $this->version->document;

        return new Envelope(
            subject: $document->title.' · '.($document->customer?->name ?? ''),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.documents.document-version', with: [
            'document' => $this->version->document,
            'version' => $this->version,
            'note' => $this->note,
            'actionUrl' => $this->actionUrl,
            'company' => app(CompanyProfile::class)->name(),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => Storage::disk($this->version->storageDisk())->get($this->version->path), basename($this->version->path))
                ->withMime('application/pdf'),
        ];
    }
}
