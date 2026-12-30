<?php

namespace Modules\Marketing;

use App\Support\CustomerRecord\CustomerRecordRegistry;
use App\Support\Documents\DocumentLinkRegistry;
use App\Support\Sequences\SequenceDefinition;
use App\Support\Sequences\SequenceRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Marketing\Console\RunAutomations;
use Modules\Marketing\Console\SendScheduledCampaigns;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Support\CampaignLinkTarget;
use Modules\Marketing\Support\MarketingCustomerRecord;

class MarketingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'marketing');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->app->make(SequenceRegistry::class)->register(new SequenceDefinition(
            key: 'marketing_campaign',
            label: 'Campagne Marketing',
            description: 'Codice progressivo delle campagne email marketing.',
            model: MarketingCampaign::class,
            column: 'code',
            prefix: 'MKT',
            format: '{PREFIX}-{YYYY}/{SEQ}',
            isEditable: false,
        ));

        $this->app->make(DocumentLinkRegistry::class)->register(new CampaignLinkTarget);
        $this->app->make(CustomerRecordRegistry::class)->register(MarketingCustomerRecord::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SendScheduledCampaigns::class, RunAutomations::class]);
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
                ->command(RunAutomations::class)->hourly()->withoutOverlapping());
            $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule
                ->command(SendScheduledCampaigns::class)->everyFiveMinutes()->withoutOverlapping());
        }
    }
}
