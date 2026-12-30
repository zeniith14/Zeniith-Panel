<?php

namespace Modules\Talent;

use Illuminate\Support\ServiceProvider;

class TalentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'talent');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
