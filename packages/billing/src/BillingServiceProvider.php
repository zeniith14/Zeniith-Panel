<?php

namespace Modules\Billing;

use App\Support\CustomerRecord\CustomerRecordRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Billing\Support\BillingCustomerRecord;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'billing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(CustomerRecordRegistry::class)->register(BillingCustomerRecord::class);
    }
}
