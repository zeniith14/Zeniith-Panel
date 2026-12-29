<?php

namespace Modules\Communications\Support;

use DirectoryTree\ImapEngine\Mailbox as Connection;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Modules\Communications\Models\Mailbox;
use Throwable;

/** Legge le email nuove senza toccarle; il segno di dove si è arrivati sta nel database. */
class MailboxReader
{
    private const PER_RUN = 50;

    public function __construct(private readonly Inbox $inbox) {}

    public function read(Mailbox $mailbox): void
    {
        $connection = $this->connect($mailbox);

        try {
            $status = $connection->inbox()->status();
            [$validity, $next] = [(int) $status['UIDVALIDITY'], (int) $status['UIDNEXT']];

            // La prima volta si parte da adesso: la posta vecchia non entra.
            if ($mailbox->uid_validity === null) {
                $mailbox->update(['uid_validity' => $validity, 'last_uid' => $next - 1]);
            } elseif ($validity !== (int) $mailbox->uid_validity) {
                $mailbox->update(['uid_validity' => $validity, 'last_uid' => max(0, $next - 1 - self::PER_RUN)]);
            }

            $uids = $connection->inbox()->messages()->uid((int) $mailbox->last_uid + 1, INF)->oldest()->uids()
                ->filter(fn (int $uid): bool => $uid > $mailbox->last_uid)->sort()->take(self::PER_RUN);

            foreach ($uids as $uid) {
                $message = $connection->inbox()->messages()->withHeaders()->withBody()->leaveUnread()->find($uid);

                if ($message !== null) {
                    // Un'email illeggibile non deve fermare quelle che la seguono.
                    try {
                        $this->receive($mailbox, $message);
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
                $mailbox->update(['last_uid' => $uid]);
            }

            $mailbox->update(['checked_at' => now(), 'last_error' => null]);
        } finally {
            $connection->disconnect();
        }
    }

    public function receive(Mailbox $mailbox, MessageInterface $mail): void
    {
        $from = mb_strtolower((string) $mail->from()?->email());

        if ($from === '' || $from === mb_strtolower($mailbox->address) || str_starts_with($from, 'mailer-daemon@')) {
            return;
        }

        $text = trim(str_replace("\r\n", "\n", (string) $mail->text()));

        if ($text === '') {
            $text = trim(html_entity_decode(strip_tags((string) preg_replace('#<(style|script|head)\b.*?</\1>#is', '', (string) $mail->html())), ENT_QUOTES | ENT_HTML5));
        }

        $names = array_map(fn ($attachment): string => basename((string) ($attachment->filename() ?? 'allegato')), $mail->attachments());

        if ($names !== []) {
            $text .= "\n\n[Allegati da leggere nella casella: ".implode(', ', $names).']';
        }

        $this->inbox->receive([
            'provider' => 'comm-email',
            'external_id' => $mail->messageId() ?: 'sha256-'.hash('sha256', (string) $mail),
            'channel' => 'email',
            'address' => $from,
            'name' => $mail->from()?->name(),
            'subject' => trim((string) $mail->subject()) ?: 'Email senza oggetto',
            'body' => $text === '' ? '(email senza testo)' : $text,
            'references' => array_values(array_unique([
                ...$mail->inReplyTo(),
                ...(preg_split('/[\s<>]+/', (string) $mail->header('References')?->getRawValue(), -1, PREG_SPLIT_NO_EMPTY) ?: []),
            ])),
        ]);
    }

    private function connect(Mailbox $mailbox): MailboxInterface
    {
        $connection = new Connection([
            'host' => $mailbox->host,
            'port' => $mailbox->port,
            'encryption' => $mailbox->encryption === 'none' ? null : $mailbox->encryption,
            'username' => $mailbox->username,
            'password' => $mailbox->password,
            'timeout' => 15,
        ]);
        $connection->connect();

        return $connection;
    }
}
