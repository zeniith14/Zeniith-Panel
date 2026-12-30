<?php

namespace Modules\Livechat;

use Illuminate\Support\ServiceProvider;

class LivechatServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'livechat');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
