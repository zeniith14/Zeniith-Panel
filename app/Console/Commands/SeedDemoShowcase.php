<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoShowcase;
use Illuminate\Console\Command;

class SeedDemoShowcase extends Command
{
    protected $signature = 'demo:showcase';

    protected $description = 'Demo pubblica: riempie il pannello di dati inventati, con date attorno a oggi';

    public function handle(DemoShowcase $showcase): int
    {
        if (! config('demo.enabled')) {
            $this->error('Serve DEMO_MODE=true.');

            return self::FAILURE;
        }

        // Nessuna email e nessun lavoro in coda: sono solo righe da mostrare.
        config(['mail.default' => 'array', 'queue.default' => 'null']);

        foreach ($showcase->run() as $section) {
            $this->line('Caricato: '.$section);
        }

        $this->info('Dati dimostrativi pronti.');

        return self::SUCCESS;
    }
}
