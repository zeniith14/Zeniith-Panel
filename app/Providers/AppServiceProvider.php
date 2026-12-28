<?php

namespace App\Providers;

use App\Contracts\NetworkDeviceProbe;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Observers\CustomerObserver;
use App\Observers\CustomerSiteObserver;
use App\Services\Network\RouterosApiProbe;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\CustomerRecord\Sources\CustomerDataSource;
use App\Support\CustomerRecord\Sources\DocumentsSource;
use App\Support\CustomerRecord\Sources\WorkOrdersSource;
use App\Support\Plugins\HoldJobsOfDisabledPlugins;
use Illuminate\Database\Connection;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NetworkDeviceProbe::class, RouterosApiProbe::class);

        // Scheda cliente: le fonti del core. I plugin aggiungono le proprie
        // dal loro provider, con la stessa register().
        $this->app->singleton(CustomerRecordRegistry::class);
        $this->app->afterResolving(CustomerRecordRegistry::class, function (CustomerRecordRegistry $registry): void {
            $registry->register(CustomerDataSource::class);
            $registry->register(WorkOrdersSource::class);
            $registry->register(DocumentsSource::class);
        });
        // I binding di NasSessionReader/NasTrafficReader/PingRunner sono
        // registrati dal plugin isp-provisioning (IspProvisioningServiceProvider),
        // se installato.
    }

    public function boot(): void
    {
        DB::extend('firebird', function ($config, $name) {
            $dsn = "firebird:dbname={$config['database']};charset={$config['charset']}";
            $pdo = new PDO($dsn, $config['username'], $config['password']);

            return new Connection($pdo, $config['database'], $config['prefix'], $config);
        });

        // Geolocalizza automaticamente le sedi cliente appena create o con
        // indirizzo modificato - vedi CustomerSiteObserver.
        CustomerSite::observe(CustomerSiteObserver::class);

        // Prepara la cartella documenti di ogni nuovo cliente.
        Customer::observe(CustomerObserver::class);

        Event::listen(JobProcessing::class, HoldJobsOfDisabledPlugins::class);

        // Il "root" è l'unico ruolo fisso rimasto: bypassa ogni controllo
        // di permesso/azione (Gate::allows, @can, $user->can(...), middleware
        // 'permission:...'), senza dover assegnargli manualmente ogni singolo
        // permesso - e resta valido automaticamente anche per i permessi
        // creati in futuro.
        Gate::before(fn (User $user, string $ability) => $user->isRoot() ? true : null);
    }
}
