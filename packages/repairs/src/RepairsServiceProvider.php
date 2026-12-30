<?php

namespace Modules\Repairs;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Repairs\Models\Repair;

class RepairsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'repairs');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'repair',
            label: 'Riparazioni',
            description: 'Assegnato quando si apre la scheda di riparazione.',
            model: Repair::class,
            column: 'number',
            prefix: 'RIP',
            isEditable: false,
        ));
    }
}
