<?php

namespace Modules\Calendar;

use App\Contracts\AgendaSource;
use Illuminate\Support\ServiceProvider;
use Modules\Calendar\Support\EventAgenda;

class CalendarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(EventAgenda::class, AgendaSource::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'calendar');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
