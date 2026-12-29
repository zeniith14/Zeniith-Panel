<?php

namespace Modules\Communications\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Communications\Models\Mailbox;
use Modules\Communications\Support\MailboxReader;
use Throwable;

class FetchMail extends Command
{
    protected $signature = 'communications:fetch-mail';

    protected $description = 'Legge le caselle email delle Comunicazioni';

    public function handle(MailboxReader $reader): int
    {
        $failed = false;

        foreach (Mailbox::query()->where('is_active', true)->get() as $mailbox) {
            try {
                $reader->read($mailbox);
            } catch (Throwable $exception) {
                $mailbox->update(['checked_at' => now(), 'last_error' => Str::limit($exception->getMessage(), 450)]);
                $this->error("{$mailbox->address}: {$exception->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
