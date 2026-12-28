<?php

namespace Modules\DaneaSync;

use App\Models\Customer;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\DaneaSync\Http\Middleware\VerifyDaneaSyncToken;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;

/**
 * Plugin "danea-sync": importa le anagrafiche clienti da Danea EasyFatt
 * (Firebird) nel gestionale, via uno script esterno che parla con
 * l'endpoint /api/danea/sync protetto da token.
 *
 * Senza questo plugin installato, il core continua a funzionare: i punti
 * di core che arricchiscono i dati cliente con quelli Danea (vedi
 * ZammadApiService, CreateZammadSecretaryContacts) controllano prima se
 * la relazione esiste (Customer::isRelation('daneaProfile')).
 */
class DaneaSyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/danea-sync.php', 'danea-sync');

        // Connessione Firebird diretta (alternativa non ancora attiva di
        // default allo script esterno): esposta come connessione DB
        // separata, senza toccare config/database.php del core.
        $this->app['config']->set(
            'database.connections.firebird',
            $this->app['config']->get('danea-sync.firebird')
        );
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'danea-sync');

        $this->app['router']->aliasMiddleware('danea.token', VerifyDaneaSyncToken::class);

        Route::middleware(['web'])->group(__DIR__.'/../routes/web.php');
        Route::prefix('api')->middleware(['api'])->group(__DIR__.'/../routes/api.php');

        // Aggiunge a Customer (core) le relazioni verso i dati Danea senza
        // che Customer debba conoscere questo plugin.
        Customer::resolveRelationUsing('daneaProfile', function (Customer $customer) {
            return $customer->hasOne(DaneaCustomerProfile::class);
        });

        Customer::resolveRelationUsing('daneaContacts', function (Customer $customer) {
            return $customer->hasMany(DaneaCustomerContact::class);
        });
    }
}
