<?php

namespace Modules\Sales;

use App\Contracts\PriceResolver;
use App\Events\ContractAccepted;
use App\Events\QuoteAccepted;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentVersionActions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Sales\Listeners\PlanFollowUp;
use Modules\Sales\Support\PriceListResolver;
use Modules\Sales\Support\SalesCustomerExtension;
use Modules\Sales\Support\SalesCustomerRecord;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PriceResolver::class, PriceListResolver::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sales');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Event::listen(QuoteAccepted::class, PlanFollowUp::class);
        Event::listen(ContractAccepted::class, PlanFollowUp::class);

        $this->app->make(DocumentVersionActions::class)->register('sales::partials.version-actions');
        $this->app->make(CustomerExtensionRegistry::class)->register(SalesCustomerExtension::class);
        $this->app->make(CustomerRecordRegistry::class)->register(SalesCustomerRecord::class);
    }
}
