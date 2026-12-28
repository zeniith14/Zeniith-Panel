<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Services\ZammadApiService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Crea/aggiorna l'Organizzazione Zammad del cliente in background - non
 * deve far aspettare (né far fallire) il salvataggio del cliente per una
 * chiamata HTTP verso un servizio esterno.
 */
class SyncCustomerToZammadJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(public int $customerId) {}

    public function uniqueId(): string
    {
        return (string) $this->customerId;
    }

    public function handle(ZammadApiService $zammad): void
    {
        $customer = Customer::find($this->customerId);

        if (! $customer) {
            return;
        }

        $alreadyLinked = (bool) $customer->zammad_organization_id;

        $zammad->syncOrganization($customer);

        // Il contatto "Segreteria" di un'organizzazione appena creata nasce
        // gia con i dati giusti: si aggiorna solo se il cliente era collegato.
        if ($alreadyLinked) {
            $zammad->syncSecretaryContact($customer->fresh());
        }
    }
}
