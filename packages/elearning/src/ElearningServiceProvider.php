<?php

namespace Modules\Elearning;

use Illuminate\Support\ServiceProvider;

class ElearningServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'elearning');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
