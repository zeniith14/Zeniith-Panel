<?php

namespace Modules\IspProvisioning;

use App\Models\SiteAssignment;
use Illuminate\Support\ServiceProvider;
use Modules\IspProvisioning\Contracts\NasSessionReader;
use Modules\IspProvisioning\Contracts\NasTrafficReader;
use Modules\IspProvisioning\Contracts\NetworkProvisioningAdapterInterface;
use Modules\IspProvisioning\Contracts\PingRunner;
use Modules\IspProvisioning\Models\ProvisioningStatusHistory;
use Modules\IspProvisioning\Services\Network\RouterosSessionReader;
use Modules\IspProvisioning\Services\Network\RouterosTrafficReader;
use Modules\IspProvisioning\Services\Network\SystemPingRunner;
use Modules\IspProvisioning\Services\NetworkProvisioning\NullNetworkProvisioningAdapter;

/**
 * Plugin "isp-provisioning": ciclo di vita del provisioning PPPoE (stato del
 * servizio + job in coda verso un adapter di rete pluggable) e controllo live
 * dei servizi (sessioni/traffico/ping sul BRAS).
 *
 * Dipende da isp-network (IpAssignment, NetworkAccessServer, ecc.) e si
 * appoggia a classi "core condivise" (NetworkDeviceProbe/RouterosApiProbe,
 * NetworkProbeException) che restano nel gestionale perché usate anche da
 * funzionalità non di provisioning.
 *
 * Senza questo plugin installato, il core continua a funzionare: le pagine
 * che linkano a "Controllo servizi"/"Servizi"/Check tecnico controllano
 * prima se la route esiste (Route::has), e SiteAssignment::ipAssignment
 * resta fornito da isp-network, non da questo plugin.
 */
class IspProvisioningServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NetworkProvisioningAdapterInterface::class, function (): NetworkProvisioningAdapterInterface {
            return new NullNetworkProvisioningAdapter;
        });

        $this->app->bind(NasTrafficReader::class, RouterosTrafficReader::class);
        $this->app->bind(NasSessionReader::class, RouterosSessionReader::class);
        $this->app->bind(PingRunner::class, SystemPingRunner::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'isp-provisioning');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        // Aggiunge a SiteAssignment (core) lo storico delle transizioni di
        // stato del provisioning, senza che SiteAssignment debba conoscere
        // questo plugin.
        SiteAssignment::resolveRelationUsing('statusHistories', function (SiteAssignment $assignment) {
            return $assignment->hasMany(ProvisioningStatusHistory::class)->orderBy('changed_at');
        });
    }
}
