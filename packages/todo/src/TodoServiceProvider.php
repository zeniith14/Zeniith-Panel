<?php

namespace Modules\Todo;

use Illuminate\Support\ServiceProvider;

class TodoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'todo');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
