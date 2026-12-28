<?php

namespace Modules\IspNetwork;

use App\Contracts\NetworkOverview;
use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use Illuminate\Support\ServiceProvider;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Support\IspNetworkOverview;

/**
 * Plugin "isp-network": infrastruttura fisica (PoP/rack/nodi/link/uplink),
 * BRAS/RADIUS (NetworkKit, NAS FreeRADIUS) e IPAM (blocchi/subnet/indirizzi/
 * assegnazioni IP).
 *
 * Questi tre sottosistemi sono fortemente interdipendenti nel gestionale
 * originale (le route sono registrate nello stesso gruppo, IpSubnet
 * referenzia NetworkKit/NetworkAccessServer, ecc.), per questo sono stati
 * estratti insieme in un unico plugin invece di tre plugin separati.
 *
 * Senza questo plugin installato, il core continua a funzionare: i punti
 * dove il core arricchisce i dati con quelli di rete (CustomerSiteController,
 * clients/show.blade.php, la sidebar)
 * controllano prima se la relazione/route/classe esiste. Contatori del menu
 * e livelli della mappa passano da App\Contracts\NetworkOverview.
 */
class IspNetworkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NetworkOverview::class, IspNetworkOverview::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'isp-network');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // Aggiunge a CustomerSite (core) la relazione verso le assegnazioni
        // IP senza che CustomerSite debba conoscere questo plugin.
        CustomerSite::resolveRelationUsing('ipAssignments', function (CustomerSite $site) {
            return $site->hasMany(IpAssignment::class);
        });

        // Idem per SiteAssignment: la singola assegnazione IP/PPPoE del
        // servizio (usata da core: lista clienti, mappa, generazione
        // contratti/placeholder) è fornita da questo plugin. Chiave e nome
        // vanno indicati: belongsTo() li dedurrebbe dal nome del metodo, che
        // in una closure non esiste, e la relazione sarebbe sempre vuota.
        SiteAssignment::resolveRelationUsing('ipAssignment', function (SiteAssignment $assignment) {
            return $assignment->belongsTo(IpAssignment::class, 'ip_assignment_id', 'id', 'ipAssignment');
        });
    }
}
