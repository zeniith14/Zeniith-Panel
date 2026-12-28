<?php

namespace Modules\Helpdesk\Console;

use Illuminate\Console\Command;
use Modules\Helpdesk\Models\Mailbox;
use Modules\Helpdesk\Support\MailboxReader;
use Throwable;

class FetchMail extends Command
{
    protected $signature = 'helpdesk:fetch-mail';

    protected $description = 'Legge le caselle email dei team e apre o aggiorna i ticket';

    public function handle(MailboxReader $reader): int
    {
        $failed = false;

        foreach (Mailbox::query()->where('is_active', true)->whereRelation('team', 'is_active', true)->get() as $mailbox) {
            try {
                $reader->read($mailbox);
            } catch (Throwable $exception) {
                // Lo si vede nelle impostazioni: le altre caselle proseguono.
                $mailbox->update(['checked_at' => now(), 'last_error' => mb_strimwidth($exception->getMessage(), 0, 500, '…')]);
                $this->error("{$mailbox->address}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
