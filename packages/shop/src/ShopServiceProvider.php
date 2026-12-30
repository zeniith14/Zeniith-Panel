<?php

namespace Modules\Shop;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Shop\Models\Order;

class ShopServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'shop');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'shop_order',
            label: 'Ordini dal negozio online',
            description: 'Assegnato quando il cliente invia l’ordine.',
            model: Order::class,
            column: 'number',
            prefix: 'WEB',
            isEditable: false,
        ));
    }
}
