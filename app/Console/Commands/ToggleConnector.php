<?php

namespace App\Console\Commands;

use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginRepository;
use Illuminate\Console\Command;

/**
 * Su un pannello già installato il passo del database non c'è più: da qui si
 * attiva o si spegne un collegamento scelto allora. I dati restano.
 */
class ToggleConnector extends Command
{
    protected $signature = 'panel:connector {package : Per esempio panel/danea-sync} {--off : Spegne il collegamento}';

    protected $description = 'Attiva o spegne un collegamento che si sceglie insieme al database.';

    public function handle(PluginRepository $plugins, PluginManager $manager): int
    {
        $connector = $plugins->connectors()->get($this->argument('package'));

        if ($connector === null) {
            $this->error('Collegamento sconosciuto. Disponibili: '.$plugins->connectors()->keys()->implode(', '));

            return self::FAILURE;
        }

        if ($this->option('off')) {
            $manager->disable($connector->package);
            $this->info("{$connector->name}: spento. I suoi dati sono conservati.");

            return self::SUCCESS;
        }

        if (! in_array(config('database.default'), $connector->databases, true)) {
            $this->error("{$connector->name} funziona solo con un database locale SQLite o MySQL.");

            return self::FAILURE;
        }

        $manager->enable($connector->package);
        $this->info("{$connector->name}: attivo.");

        return self::SUCCESS;
    }
}
