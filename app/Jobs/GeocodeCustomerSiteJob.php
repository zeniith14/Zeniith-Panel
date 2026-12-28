<?php

namespace App\Jobs;

use App\Models\CustomerSite;
use App\Services\CustomerSiteGeocoder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Geolocalizza automaticamente una sede in background, senza far aspettare
 * l'utente che sta salvando il form (le chiamate a Nominatim/ArcGIS possono
 * richiedere qualche secondo). Va in coda invece che essere sincrona.
 */
class GeocodeCustomerSiteJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  bool  $force  true quando l'indirizzo è cambiato e le
     *                       coordinate esistenti (ormai riferite al vecchio
     *                       indirizzo) vanno ricalcolate, non solo riempite
     *                       se mancanti.
     */
    public function __construct(
        public int $customerSiteId,
        public bool $force = false,
    ) {}

    public function handle(CustomerSiteGeocoder $geocoder): void
    {
        $site = CustomerSite::find($this->customerSiteId);

        // La sede potrebbe essere stata cancellata nel frattempo, o aver
        // già ricevuto coordinate manuali prima che il job partisse: in
        // entrambi i casi geocodeAndSave() gestisce già il caso in modo
        // sicuro (guard clause), qui basta il null-check sul modello.
        if (! $site) {
            return;
        }

        $geocoder->geocodeAndSave($site, force: $this->force);
    }
}
