<?php

namespace Modules\Rental;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Rental\Models\Rental;

class RentalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'rental');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'rental',
            label: 'Noleggi',
            description: 'Assegnato quando si prenota.',
            model: Rental::class,
            column: 'number',
            prefix: 'NOL',
            isEditable: false,
        ));
    }
}
