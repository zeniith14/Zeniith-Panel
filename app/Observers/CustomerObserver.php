<?php

namespace App\Observers;

use App\Jobs\SyncCustomerToZammadJob;
use App\Models\Customer;
use App\Support\CustomerFolder;
use App\Support\CustomerFolderManager;

/**
 * Ogni cliente Zeniith deve avere la sua Organizzazione su Zammad (prima
 * parte dell'integrazione col ticketing già in uso, vedi ZammadApiService) -
 * sincronizzata automaticamente qui, non a mano.
 */
class CustomerObserver
{
    private const SYNCED_FIELDS = ['name', 'vat_number', 'email', 'phone'];

    public function __construct(
        private readonly CustomerFolder $folder,
        private readonly CustomerFolderManager $folderManager,
    ) {}

    public function created(Customer $customer): void
    {
        SyncCustomerToZammadJob::dispatch($customer->id);

        // Creazione della cartella su disco: rapida, locale, nessuna
        // chiamata esterna - a differenza di Zammad non serve un job in coda.
        $this->folder->ensure($customer);
        $this->folderManager->rootFor($customer);
    }

    public function updated(Customer $customer): void
    {
        // Solo se uno dei campi che finiscono davvero su Zammad (nome,
        // usato come nome dell'Organizzazione; P.IVA/email/telefono, nella
        // nota) è cambiato - non ha senso risincronizzare per un salvataggio
        // che riguarda solo, ad esempio, i parametri del bot di monitoraggio.
        if (! $customer->wasChanged(self::SYNCED_FIELDS)) {
            return;
        }

        SyncCustomerToZammadJob::dispatch($customer->id);
    }
}
