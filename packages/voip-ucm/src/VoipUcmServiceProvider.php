<?php

namespace Modules\VoipUcm;

use App\Models\CustomerSite;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\VoipUcm\Console\ImportCalls;
use Modules\VoipUcm\Models\UcmExtension;

/**
 * Plugin "voip-ucm": integrazione col centralino Grandstream UCM (telefonia)
 * di una sede - configurazione CDR API/API generale (colonne ucm_* sulla
 * tabella core customer_sites, invariate se il plugin non è installato:
 * stesso principio di zabbix_url/radius_username), mappatura interno
 * telefonico -> dipendente (tabella dedicata UcmExtension) e statistiche
 * chiamate per il report mensile.
 *
 * Senza questo plugin installato, il core continua a funzionare:
 * CustomerSite::hasUcmIntegration() resta sempre false (colonne ucm_*
 * inesistenti o vuote) e la UI (bottone "Centralino UCM", link "Interni ->
 * PC") controlla la route prima di linkarla.
 */
class VoipUcmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/voip-ucm.php', 'voip-ucm');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'voip-ucm');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->commands([ImportCalls::class]);

        if (filled(config('voip-ucm.call_log.site_id'))) {
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
                ->command(ImportCalls::class)->everyFiveMinutes()->withoutOverlapping(10));
        }

        // Collegamento interno telefonico -> dipendente di questa sede,
        // fornito da questo plugin senza che CustomerSite (core) debba
        // conoscere UcmExtension direttamente.
        CustomerSite::resolveRelationUsing('ucmExtensions', function (CustomerSite $site) {
            return $site->hasMany(UcmExtension::class);
        });
    }
}
