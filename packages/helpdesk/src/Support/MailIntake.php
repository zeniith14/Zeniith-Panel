<?php

namespace Modules\Helpdesk\Support;

use App\Models\Customer;
use DirectoryTree\ImapEngine\Attachment;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Helpdesk\Http\Requests\MessageRequest;
use Modules\Helpdesk\Models\Mailbox;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Models\Ticket;

/** Trasforma un'email in un ticket nuovo, o in un messaggio del ticket a cui risponde. */
class MailIntake
{
    public function __construct(private readonly TicketService $tickets) {}

    public function receive(Mailbox $mailbox, MessageInterface $mail): ?Ticket
    {
        $from = mb_strtolower((string) $mail->from()?->email());
        // Senza Message-ID l'impronta del contenuto fa lo stesso lavoro.
        $messageId = $mail->messageId() ?: 'sha256-'.hash('sha256', (string) $mail);
        $messageId = strlen($messageId) > 191 ? 'sha256-'.hash('sha256', $messageId) : $messageId;

        if ($from === mb_strtolower($mailbox->address) || Message::query()->where('email_message_id', $messageId)->exists()) {
            return null;
        }

        $subject = trim((string) $mail->subject());
        $automatic = $this->isAutomatic($mail, $from);
        $ticket = $this->repliedTicket($mail, $subject, $from);

        // Assenze e mancate consegne non aprono ticket né contano come risposta
        // del cliente, ma chi segue la richiesta deve saperlo.
        if ($automatic && $ticket === null) {
            return null;
        }

        [$files, $skipped] = $this->files($mail);
        $body = $this->body($mail);
        if ($skipped !== []) {
            $body .= "\n\n[Allegati non salvati, da leggere nella casella: ".implode(', ', $skipped).']';
        }

        try {
            return DB::transaction(function () use ($mailbox, $mail, $from, $messageId, $subject, $automatic, $ticket, $files, $body): Ticket {
                $ticket ??= $this->open($mailbox, $mail, $subject, $from);
                $this->tickets->addMessage(
                    $ticket,
                    null,
                    $automatic ? 'note' : 'customer',
                    Str::limit($automatic ? "Risposta automatica: {$subject}\n\n{$body}" : $body, 20000),
                    files: $files,
                    origin: ['emailed_from' => $from === '' ? null : Str::limit($from, 250), 'email_message_id' => $messageId],
                );

                return $ticket;
            });
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }
    }

    private function open(Mailbox $mailbox, MessageInterface $mail, string $subject, string $from): Ticket
    {
        $customer = $this->customer($from);

        return $this->tickets->open([
            'title' => Str::limit($subject === '' ? 'Email senza oggetto' : $subject, 250),
            'channel' => 'email',
            'team_id' => $mailbox->team_id,
            'customer_id' => $customer?->id,
            'contact_name' => Str::limit($mail->from()?->name() ?: $from, 250),
            'contact_email' => $from === '' ? null : $from,
            'contact_phone' => $customer?->phone,
        ]);
    }

    /**
     * Il ticket a cui l'email risponde. I riferimenti li conosce solo chi ha
     * ricevuto la nostra email; il numero nell'oggetto invece si indovina,
     * quindi vale soltanto se a scrivere è il referente o il cliente.
     */
    private function repliedTicket(MessageInterface $mail, string $subject, string $from): ?Ticket
    {
        $references = array_unique([
            ...$mail->inReplyTo(),
            ...(preg_split('/[\s<>]+/', (string) $mail->header('References')?->getRawValue(), -1, PREG_SPLIT_NO_EMPTY) ?: []),
        ]);

        $ticket = Message::query()->whereIn('email_message_id', $references)->latest('id')->first()?->ticket;
        if ($ticket !== null) {
            return $ticket;
        }

        // Il formato dei numeri si può cambiare: si provano tutte le parole
        // dell'oggetto che potrebbero essere un codice.
        preg_match_all('/[A-Za-z0-9](?:[A-Za-z0-9\-\/._]*[A-Za-z0-9])?/', $subject, $words);
        $codes = array_filter($words[0], fn (string $word): bool => strlen($word) >= 4 && preg_match('/\d/', $word) === 1);

        return Ticket::query()->with('customer')->whereIn('number', $codes)->latest('id')->get()
            ->first(fn (Ticket $ticket): bool => in_array(
                $from,
                array_map(mb_strtolower(...), [...Contact::emails($ticket->contact_email), ...Contact::emails($ticket->customer?->email)]),
                true,
            ));
    }

    /** Il cliente con quell'indirizzo, solo se è uno e uno soltanto. */
    private function customer(string $from): ?Customer
    {
        if ($from === '') {
            return null;
        }

        $matches = Customer::query()->whereLike('email', '%'.addcslashes($from, '%_\\').'%')->get()
            ->filter(fn (Customer $customer): bool => in_array($from, array_map(mb_strtolower(...), Contact::emails($customer->email)), true));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function isAutomatic(MessageInterface $mail, string $from): bool
    {
        $header = fn (string $name): string => mb_strtolower((string) $mail->header($name)?->getRawValue());

        return $from === ''
            || str_starts_with($from, 'mailer-daemon@')
            || str_contains($header('Auto-Submitted'), 'auto-replied')
            || str_contains($header('Content-Type'), 'multipart/report')
            || $header('X-Autoreply') !== '';
    }

    private function body(MessageInterface $mail): string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $mail->text()));
        if ($text === '') {
            $text = $this->plain((string) $mail->html());
        }

        // Toglie la nostra email citata in fondo, ma solo se sotto non c'è altro
        // di scritto: chi risponde in mezzo alla citazione non perde niente.
        $text = preg_replace('/\n(?:[^\n]*\n){0,1}[^\n]*(?:ha scritto|wrote):\s*(?:\n\s*(?:>[^\n]*)?)*$/u', '', "\n".$text) ?? $text;

        return trim($text) === '' ? '(email senza testo)' : trim($text);
    }

    private function plain(string $html): string
    {
        $html = preg_replace(['#<(style|script|head)\b.*?</\1>#is', '#<br\s*/?>#i', '#</(p|div|tr|li|h[1-6])>#i'], ['', "\n", "\n"], $html) ?? '';
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace(['/[ \t\x{00A0}]+/u', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text) ?? '');
    }

    /** @return array{0: list<UploadedFile>, 1: list<string>} Allegati accettati e nomi di quelli scartati. */
    private function files(MessageInterface $mail): array
    {
        $files = [];
        $skipped = [];

        /** @var Attachment $attachment */
        foreach ($mail->attachments() as $attachment) {
            $name = Str::limit(basename(str_replace('\\', '/', $attachment->filename() ?? 'allegato')), 200, '');
            $path = tempnam(sys_get_temp_dir(), 'helpdesk');
            file_put_contents($path, $attachment->contents());
            $file = new UploadedFile($path, $name, test: true);

            // Stesse regole dei file caricati a mano: il tipo si legge dal contenuto.
            if (count($files) < 10 && Validator::make(['file' => $file], ['file' => MessageRequest::FILE_RULES])->passes()) {
                $files[] = $file;
            } else {
                $skipped[] = $name;
                unlink($path);
            }
        }

        return [$files, $skipped];
    }
}
