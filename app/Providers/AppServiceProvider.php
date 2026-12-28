<?php

namespace App\Providers;

use App\Contracts\NetworkDeviceProbe;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Observers\CustomerObserver;
use App\Observers\CustomerSiteObserver;
use App\Observers\UserObserver;
use App\Observers\WorkOrderObserver;
use App\Services\Network\RouterosApiProbe;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NetworkDeviceProbe::class, RouterosApiProbe::class);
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

        // Sincronizza ogni cliente come Organizzazione su Zammad (ticketing)
        // - vedi CustomerObserver/ZammadApiService.
        Customer::observe(CustomerObserver::class);

        // Stato e assegnazione degli ordini di lavoro restano allineati ai
        // ticket Zammad - vedi WorkOrderObserver/ZammadWorkOrderSync.
        WorkOrder::observe(WorkOrderObserver::class);
        User::observe(UserObserver::class);

        // Il "root" è l'unico ruolo fisso rimasto: bypassa ogni controllo
        // di permesso/azione (Gate::allows, @can, $user->can(...), middleware
        // 'permission:...'), senza dover assegnargli manualmente ogni singolo
        // permesso - e resta valido automaticamente anche per i permessi
        // creati in futuro.
        Gate::before(fn (User $user, string $ability) => $user->isRoot() ? true : null);
    }
}
