<?php

namespace Modules\Approvals;

use Illuminate\Support\ServiceProvider;

class ApprovalsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'approvals');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
