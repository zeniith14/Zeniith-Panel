<?php

namespace App\Console\Commands;

use App\Support\Updates\HostSystem;
use Illuminate\Console\Command;

class RecordHostSystem extends Command
{
    protected $signature = 'panel:record-host {--system= : windows, linux o macos} {--name= : es. Ubuntu 24.04 LTS}';

    protected $description = 'Ricorda il sistema che ospita il pannello: lo usano gli script';

    protected $hidden = true;

    public function handle(HostSystem $host): int
    {
        $system = (string) $this->option('system');

        if (! in_array($system, HostSystem::FAMILIES, true)) {
            $this->error('Sistema non previsto: '.$system);

            return self::FAILURE;
        }

        $host->record($system, (string) $this->option('name'));

        return self::SUCCESS;
    }
}
