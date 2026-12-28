<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Support\Facades\Storage;

/**
 * Ogni cliente ha una sua cartella su disco (storage/app/private/customers/
 * {id}) per documenti che non hanno un posto strutturato nel gestionale
 * (contratti, foto, allegati vari) - il template del report resta nel
 * database (CustomerReportTemplate), questa cartella non lo tocca.
 *
 * Il nome della cartella è l'id del cliente, non il nome o il codice: un
 * cliente può essere rinominato e il suo codice può cambiare, l'id no -
 * rinominare la cartella per stare dietro a un nome che cambia sarebbe
 * fragile e inutile (chi la apre lo fa dalla scheda cliente, non
 * sfogliando l'elenco delle cartelle a mano).
 */
class CustomerFolder
{
    private const ROOT = 'customers';

    public function path(Customer $customer): string
    {
        return self::ROOT.'/'.$customer->id;
    }

    public function ensure(Customer $customer): void
    {
        $path = $this->path($customer);

        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->makeDirectory($path);
        }
    }

    /**
     * Cancella la cartella SOLO se non contiene nulla - un cliente
     * archiviato da un plugin con documenti caricati a mano nella sua cartella
     * non deve perderli silenziosamente.
     */
    public function deleteIfEmpty(Customer $customer): void
    {
        $path = $this->path($customer);
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return;
        }

        $isEmpty = $disk->allFiles($path) === [] && $disk->allDirectories($path) === [];

        if ($isEmpty) {
            $disk->deleteDirectory($path);
        }
    }
}
