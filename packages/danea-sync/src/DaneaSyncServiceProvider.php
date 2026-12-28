<?php

namespace Modules\DaneaSync;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ExternalIdentifier;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\DaneaSync\Http\Middleware\VerifyDaneaSyncToken;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Modules\DaneaSync\Support\DaneaCustomerExtension;
use Modules\DaneaSync\Support\DaneaLink;

/**
 * Plugin "danea-sync": importa le anagrafiche clienti da Danea EasyFatt
 * (Firebird) nel gestionale, via uno script esterno che parla con
 * l'endpoint /api/danea/sync protetto da token.
 *
 * Il core non conosce Danea: i codici stanno in external_identifiers e tutto ciò che
 * si vede nelle pagine dei clienti lo aggiunge DaneaCustomerExtension.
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

        foreach ([Customer::class, CustomerSite::class] as $model) {
            $model::resolveRelationUsing('daneaLink', fn (Customer|CustomerSite $record) => $record
                ->morphOne(ExternalIdentifier::class, 'entity')->where('provider', DaneaLink::PROVIDER));
        }

        $this->app->make(CustomerExtensionRegistry::class)->register(DaneaCustomerExtension::class);
    }
}
