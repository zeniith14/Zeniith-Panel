<?php

namespace Modules\Recruitment;

use Illuminate\Support\ServiceProvider;

class RecruitmentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'recruitment');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
