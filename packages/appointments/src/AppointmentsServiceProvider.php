<?php

namespace Modules\Appointments;

use App\Contracts\AgendaSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Appointments\Console\SendReminders;
use Modules\Appointments\Support\AppointmentAgenda;

class AppointmentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([AppointmentAgenda::class], AgendaSource::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'appointments');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        if ($this->app->runningInConsole()) {
            $this->commands([SendReminders::class]);
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
                ->command(SendReminders::class)->dailyAt('10:00')->timezone(config('app.display_timezone'))->withoutOverlapping());
        }
    }
}
