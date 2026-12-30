<?php

namespace Modules\Purchasing;

use App\Enums\SequenceReset;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Purchasing\Models\PurchaseOrder;
use Modules\Purchasing\Models\Receipt;

class PurchasingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'purchasing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $sequences = $this->app->make(SequenceRegistry::class);
        $sequences->register(new SequenceDefinition(
            key: 'purchase',
            label: 'Ordini ai fornitori',
            description: 'Assegnato quando si crea la bozza.',
            model: PurchaseOrder::class,
            column: 'number',
            prefix: 'ODA',
            isEditable: false,
        ));
        $sequences->register(new SequenceDefinition(
            key: 'receipt',
            label: 'Ricezioni di merce',
            description: 'Assegnato a ogni ricezione.',
            model: Receipt::class,
            column: 'number',
            prefix: 'BEM',
            format: '{PREFIX}-{SEQ}',
            digits: 6,
            reset: SequenceReset::Never,
            isEditable: false,
        ));
    }
}
