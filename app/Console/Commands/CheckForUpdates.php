<?php

namespace App\Console\Commands;

use App\Support\Updates\UpdateChecker;
use Illuminate\Console\Command;

class CheckForUpdates extends Command
{
    protected $signature = 'panel:check-updates';

    protected $description = 'Controlla se esiste una versione più nuova del pannello';

    public function handle(UpdateChecker $checker): int
    {
        $checker->check();

        return self::SUCCESS;
    }
}
