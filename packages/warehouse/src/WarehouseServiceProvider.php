<?php

namespace Modules\Warehouse;

use App\Contracts\StockIssuer;
use App\Contracts\StockReceiver;
use App\Contracts\StockShortages;
use App\Enums\SequenceReset;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Warehouse\Models\StockMovement;
use Modules\Warehouse\Support\WarehouseCustomerRecord;
use Modules\Warehouse\Support\WarehouseStockIssuer;
use Modules\Warehouse\Support\WarehouseStockShortages;

class WarehouseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StockIssuer::class, WarehouseStockIssuer::class);
        $this->app->bind(StockReceiver::class, WarehouseStockIssuer::class);
        $this->app->bind(StockShortages::class, WarehouseStockShortages::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'warehouse');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'stock_movement',
            label: 'Movimenti di magazzino',
            description: 'Assegnato a ogni carico, scarico, trasferimento, reso o rettifica.',
            model: StockMovement::class,
            column: 'number',
            prefix: 'MOV',
            format: '{PREFIX}-{SEQ}',
            digits: 6,
            reset: SequenceReset::Never,
            isEditable: false,
        ));

        $this->app->make(CustomerRecordRegistry::class)->register(WarehouseCustomerRecord::class);
    }
}
