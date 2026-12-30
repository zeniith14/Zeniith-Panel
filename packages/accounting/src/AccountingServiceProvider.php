<?php

namespace Modules\Accounting;

use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Support\ServiceProvider;
use Modules\Accounting\Models\Entry;

class AccountingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'accounting');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'journal_entry',
            label: 'Registrazioni contabili',
            description: 'Assegnato a ogni registrazione.',
            model: Entry::class,
            column: 'number',
            prefix: 'REG',
            digits: 6,
            isEditable: false,
        ));
    }
}
