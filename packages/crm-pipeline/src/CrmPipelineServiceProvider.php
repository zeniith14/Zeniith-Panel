<?php

namespace Modules\CrmPipeline;

use App\Contracts\LeadIntake;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\CrmPipeline\Support\PipelineCustomerRecord;
use Modules\CrmPipeline\Support\WebLeadIntake;

class CrmPipelineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LeadIntake::class, WebLeadIntake::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'crm-pipeline');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(CustomerRecordRegistry::class)->register(PipelineCustomerRecord::class);
    }
}
