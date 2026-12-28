<?php

namespace Modules\Helpdesk\Support;

use DirectoryTree\ImapEngine\Mailbox as Connection;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Modules\Helpdesk\Models\Mailbox;
use Throwable;

/**
 * Legge le email nuove di una casella senza toccarle: restano lì, lette o non
 * lette come prima. Il segno di dove si è arrivati sta nel database.
 */
class MailboxReader
{
    private const PER_RUN = 50;

    public function __construct(private readonly MailIntake $intake) {}

    /** Prova l'accesso e segna il punto di partenza: le email già presenti non diventano ticket. */
    public function start(Mailbox $mailbox): void
    {
        $connection = $this->connect($mailbox);

        try {
            [$validity, $next] = $this->status($connection);
            $mailbox->fill(['uid_validity' => $validity, 'last_uid' => $next - 1, 'last_error' => null, 'checked_at' => now()]);
        } finally {
            $connection->disconnect();
        }
    }

    public function read(Mailbox $mailbox): void
    {
        $connection = $this->connect($mailbox);

        try {
            [$validity, $next] = $this->status($connection);

            // Il server ha rinumerato i messaggi: il vecchio segno non vale più.
            // Si rilegge da capo, i Message-ID già visti vengono scartati.
            if ($validity !== (int) $mailbox->uid_validity) {
                $mailbox->update(['uid_validity' => $validity, 'last_uid' => max(0, $next - 1 - self::PER_RUN)]);
            }

            $uids = $connection->inbox()->messages()->uid((int) $mailbox->last_uid + 1, INF)->oldest()->uids()
                ->filter(fn (int $uid): bool => $uid > $mailbox->last_uid)->sort()->take(self::PER_RUN);

            foreach ($uids as $uid) {
                $message = $connection->inbox()->messages()->withHeaders()->withBody()->leaveUnread()->find($uid);
                if ($message !== null) {
                    $this->receive($mailbox, $message);
                }
                $mailbox->update(['last_uid' => $uid]);
            }

            $mailbox->update(['checked_at' => now(), 'last_error' => null]);
        } finally {
            $connection->disconnect();
        }
    }

    /** Un'email illeggibile non deve fermare tutte quelle che la seguono. */
    private function receive(Mailbox $mailbox, MessageInterface $message): void
    {
        try {
            $this->intake->receive($mailbox, $message);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @return array{0: int, 1: int} UIDVALIDITY e UID che avrà il prossimo messaggio. */
    private function status(MailboxInterface $connection): array
    {
        $status = $connection->inbox()->status();

        return [(int) $status['UIDVALIDITY'], (int) $status['UIDNEXT']];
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
