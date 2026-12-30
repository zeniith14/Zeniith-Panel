<?php

namespace Modules\Pos;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Pos\Models\Sale;

class PosServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'pos');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'pos_sale',
            label: 'Vendite al banco',
            description: 'Assegnato quando si incassa.',
            model: Sale::class,
            column: 'number',
            prefix: 'CAS',
            digits: 6,
            isEditable: false,
        ));
    }
}
