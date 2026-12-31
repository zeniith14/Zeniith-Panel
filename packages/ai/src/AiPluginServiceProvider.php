<?php

namespace Modules\Ai;

use App\Contracts\AiAssistant;
use Illuminate\Support\ServiceProvider;
use Modules\Ai\Support\Assistant;

class AiPluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiAssistant::class, Assistant::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'ai');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
    }
}
