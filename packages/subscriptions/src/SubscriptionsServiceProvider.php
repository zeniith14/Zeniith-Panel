<?php

namespace Modules\Subscriptions;

use App\Models\Customer;
use App\Models\DocumentLine;
use App\Models\DocumentTaxSummary;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use App\Enums\SequenceReset;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Subscriptions\Console\RenewSubscriptions;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Support\SubscriptionCustomerExtension;
use Modules\Subscriptions\Support\SubscriptionCustomerRecord;

class SubscriptionsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'subscriptions');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->commands([RenewSubscriptions::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('subscriptions:renew')->dailyAt('05:00')->withoutOverlapping();
        });

        // Il database cancella gli abbonamenti insieme al cliente, ma non le loro righe.
        Customer::deleting(function (Customer $customer): void {
            $ids = Subscription::query()->select('id')->where('customer_id', $customer->id);

            DocumentLine::query()->where('lineable_type', Subscription::class)->whereIn('lineable_id', $ids)->delete();
            DocumentTaxSummary::query()->where('lineable_type', Subscription::class)->whereIn('lineable_id', $ids)->delete();
        });

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'subscription',
            label: 'Abbonamenti',
            description: 'Assegnato quando si crea l\'abbonamento.',
            model: Subscription::class,
            column: 'number',
            prefix: 'ABB',
            format: '{PREFIX}-{SEQ}',
            digits: 5,
            reset: SequenceReset::Never,
        ));

        $this->app->make(CustomerExtensionRegistry::class)->register(SubscriptionCustomerExtension::class);
        $this->app->make(CustomerRecordRegistry::class)->register(SubscriptionCustomerRecord::class);
    }
}
