<?php

namespace App\Observers;

use App\Jobs\GeocodeCustomerSiteJob;
use App\Jobs\SyncCustomerToZammadJob;
use App\Models\CustomerSite;

/**
 * Geolocalizza automaticamente una sede appena creata o quando il suo
 * indirizzo cambia - l'utente non deve più cliccare "Geolocalizza
 * dall'indirizzo" a mano. Rispetta comunque le coordinate manuali: se
 * qualcuno ha già impostato una posizione a mano (position_source
 * 'manual', o coordinate già presenti), non viene mai sovrascritta (la
 * guardia vera e propria è dentro CustomerSiteGeocoder::geocodeAndSave()).
 */
class CustomerSiteObserver
{
    private const ADDRESS_FIELDS = ['address', 'city', 'province', 'postal_code', 'country'];

    /**
     * Handle the CustomerSite "created" event.
     */
    public function created(CustomerSite $customerSite): void
    {
        SyncCustomerToZammadJob::dispatch($customerSite->customer_id);

        if ($customerSite->hasCoordinates()) {
            return;
        }

        GeocodeCustomerSiteJob::dispatch($customerSite->id);
    }

    /**
     * Handle the CustomerSite "updated" event.
     */
    public function updated(CustomerSite $customerSite): void
    {
        // Solo se l'indirizzo è effettivamente cambiato: non ha senso
        // rilanciare una geolocalizzazione ogni volta che si salva il form
        // per un motivo che non c'entra con la posizione (es. cambio nome).
        if (! $customerSite->wasChanged(self::ADDRESS_FIELDS)) {
            if ($customerSite->wasChanged('site_type')) {
                SyncCustomerToZammadJob::dispatch($customerSite->customer_id);
            }

            return;
        }

        // Le sedi (legale e operativa) finiscono anche sull'Organizzazione Zammad.
        SyncCustomerToZammadJob::dispatch($customerSite->customer_id);

        // Una posizione impostata a mano non va mai toccata da qui.
        if ($customerSite->position_source === 'manual') {
            return;
        }

        // force: true perché l'indirizzo (quindi anche le vecchie
        // coordinate, se presenti) non è più quello geolocalizzato finora.
        GeocodeCustomerSiteJob::dispatch($customerSite->id, force: true);
    }
}
