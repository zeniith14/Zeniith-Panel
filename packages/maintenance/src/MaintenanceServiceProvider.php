<?php

namespace Modules\Maintenance;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Maintenance\Console\PlanPreventive;

class MaintenanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'maintenance');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        if ($this->app->runningInConsole()) {
            $this->commands([PlanPreventive::class]);
        }
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->command('maintenance:preventive')->dailyAt('05:30')->withoutOverlapping();
        });
    }
}
