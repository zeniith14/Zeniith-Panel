<?php

namespace Modules\Marketing\Console;

use App\Support\LocalDate;
use Illuminate\Console\Command;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Support\CampaignSender;

class SendScheduledCampaigns extends Command
{
    protected $signature = 'marketing:send-scheduled';

    protected $description = 'Spedisce le campagne programmate arrivate all\'ora prevista';

    public function handle(CampaignSender $sender): int
    {
        // L'ora programmata è quella scritta a mano, nel fuso di chi usa il pannello.
        MarketingCampaign::query()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', LocalDate::wallClock())
            ->get()
            ->each(function (MarketingCampaign $campaign) use ($sender): void {
                $result = $sender->send($campaign);
                if ($result !== null) {
                    $this->info("{$campaign->code}: {$result['sent']} inviate, {$result['failed']} errori.");
                }
            });

        return self::SUCCESS;
    }
}
