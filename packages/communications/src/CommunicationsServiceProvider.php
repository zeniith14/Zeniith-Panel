<?php

namespace Modules\Communications;

use App\Events\CallRecorded;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Communications\Console\FetchMail;
use Modules\Communications\Listeners\LogCall;
use Modules\Communications\Support\CommunicationCustomerExtension;
use Modules\Communications\Support\CommunicationCustomerRecord;
use Modules\Communications\Support\ConversationLinkTarget;

class CommunicationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'communications');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->commands([FetchMail::class]);

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
            ->command(FetchMail::class)->everyMinute()->withoutOverlapping(10));

        Event::listen(CallRecorded::class, LogCall::class);
        $this->app->make(CustomerExtensionRegistry::class)->register(CommunicationCustomerExtension::class);
        $this->app->make(CustomerRecordRegistry::class)->register(CommunicationCustomerRecord::class);
        $this->app->make(DocumentLinkRegistry::class)->register(new ConversationLinkTarget);
    }
}
