<?php

namespace Modules\CrmPipeline;

use Illuminate\Support\ServiceProvider;

class CrmPipelineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'crm-pipeline');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
