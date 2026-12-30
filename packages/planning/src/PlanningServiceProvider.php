<?php

namespace Modules\Planning;

use Illuminate\Support\ServiceProvider;

class PlanningServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'planning');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
