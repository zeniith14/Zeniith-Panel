<?php

namespace Modules\Fleet;

use Illuminate\Support\ServiceProvider;

class FleetServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'fleet');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
