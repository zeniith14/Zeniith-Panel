<?php

namespace Modules\Lunch;

use Illuminate\Support\ServiceProvider;

class LunchServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'lunch');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
