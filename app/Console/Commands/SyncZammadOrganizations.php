<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\ZammadApiService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Porta su Zammad TUTTI i clienti non ancora collegati: con le stesse regole
 * della sincronizzazione normale (un'organizzazione con lo stesso nome viene
 * collegata, mai duplicata; con piu corrispondenze non si crea nulla).
 * Senza --apply mostra solo cosa succederebbe.
 */
#[Signature('zammad:sync-organizations {--apply : Crea/collega davvero (senza, e solo una simulazione)}')]
#[Description('Crea su Zammad le Organizzazioni di tutti i clienti non ancora collegati, senza duplicati')]
class SyncZammadOrganizations extends Command
{
    public function handle(ZammadApiService $zammad): int
    {
        if (! $zammad->isConfigured()) {
            $this->error('Zammad non è configurato (ZAMMAD_URL/ZAMMAD_API_TOKEN mancanti).');

            return self::FAILURE;
        }

        $customers = Customer::query()
            ->whereNull('zammad_organization_id')
            ->whereNull('danea_excluded_at')
            ->orderBy('name')
            ->get();

        if (! $this->option('apply')) {
            $this->info("Simulazione: {$customers->count()} clienti da sincronizzare. Nessuna modifica fatta, rilancia con --apply.");

            return self::SUCCESS;
        }

        if (! $zammad->cacheOrganizations()) {
            $this->error('Impossibile leggere le organizzazioni da Zammad: nessuna modifica fatta.');

            return self::FAILURE;
        }

        $failed = [];

        foreach ($customers as $customer) {
            $zammad->syncOrganization($customer);

            if (! $customer->fresh()->zammad_organization_id) {
                $failed[] = $customer->name;
            }
        }

        $this->info(($customers->count() - count($failed)).' clienti sincronizzati.');

        if ($failed !== []) {
            $this->warn(count($failed).' non sincronizzati (nome ambiguo o errore Zammad, vedi i log):');
            foreach ($failed as $name) {
                $this->line("- {$name}");
            }
        }

        return self::SUCCESS;
    }
}
