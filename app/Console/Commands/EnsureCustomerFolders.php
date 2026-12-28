<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Support\CustomerFolder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Backfill una tantum: CustomerFolder::ensure() viene chiamato in automatico
 * solo alla creazione di un NUOVO cliente (CustomerObserver) - questo
 * comando crea la cartella mancante ai clienti che esistevano già prima
 * che questa funzionalità entrasse in produzione.
 */
#[Signature('customers:ensure-folders')]
#[Description('Crea la cartella su disco per ogni cliente che non ce l\'ha ancora')]
class EnsureCustomerFolders extends Command
{
    public function handle(CustomerFolder $folder): int
    {
        $customers = Customer::query()->orderBy('id')->get();

        if ($customers->isEmpty()) {
            $this->info('Nessun cliente trovato.');

            return self::SUCCESS;
        }

        $progress = $this->output->createProgressBar($customers->count());
        $progress->start();

        foreach ($customers as $customer) {
            $folder->ensure($customer);
            $progress->advance();
        }

        $progress->finish();
        $this->newLine(2);
        $this->info("Cartelle verificate/create per {$customers->count()} clienti.");

        return self::SUCCESS;
    }
}
