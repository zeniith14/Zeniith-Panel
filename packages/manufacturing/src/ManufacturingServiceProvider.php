<?php

namespace Modules\Manufacturing;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Manufacturing\Models\Production;

class ManufacturingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'manufacturing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'manufacturing',
            label: 'Ordini di produzione',
            description: 'Assegnato quando si crea l’ordine.',
            model: Production::class,
            column: 'number',
            prefix: 'PRD',
            isEditable: false,
        ));
    }
}
