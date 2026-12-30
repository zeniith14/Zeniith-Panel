<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Dice a panel.sh e panel.ps1 quale database salvare, leggendo la stessa
 * configurazione dell'app invece di interpretare .env dallo script.
 */
class ShowDatabaseConfig extends Command
{
    protected $signature = 'panel:db-config';

    protected $description = 'Stampa la connessione al database, un valore per riga (contiene la password): lo usano gli script di copia';

    protected $hidden = true;

    public function handle(): int
    {
        $connection = (array) config('database.connections.'.config('database.default'));
        $driver = (string) ($connection['driver'] ?? '');

        // Senza il file sqlite il wizard non è ancora stato completato.
        if ($driver === 'sqlite' && ! is_file((string) $connection['database'])) {
            $driver = 'none';
        }

        foreach ([
            $driver,
            $connection['host'] ?? '',
            $connection['port'] ?? '',
            $connection['database'] ?? '',
            $connection['username'] ?? '',
            $connection['password'] ?? '',
            $connection['sslmode'] ?? '',
        ] as $value) {
            $this->output->writeln((string) $value, OutputInterface::OUTPUT_RAW);
        }

        return self::SUCCESS;
    }
}
