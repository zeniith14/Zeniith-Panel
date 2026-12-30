<?php

namespace Modules\Quality;

use App\Contracts\QualityGate;
use Illuminate\Support\ServiceProvider;
use Modules\Quality\Support\Gate;

class QualityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(QualityGate::class, Gate::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'quality');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
