<?php

namespace Modules\Surveys;

use Illuminate\Support\ServiceProvider;

class SurveysServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'surveys');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
