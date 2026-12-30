<?php

namespace Modules\Marketing\Support;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Marketing\Mail\CampaignMail;
use Modules\Marketing\Models\MarketingCampaign;
use Modules\Marketing\Models\MarketingDelivery;
use Modules\Marketing\Models\MarketingSubscriber;
use Modules\Marketing\Models\MarketingSuppression;
use Throwable;

final class CampaignSender
{
    /** Gli iscritti attivi della lista, senza gli indirizzi esclusi. */
    public function recipients(MarketingCampaign $campaign)
    {
        return $campaign->list->subscribers()
            ->where('status', 'subscribed')
            ->whereNotIn('email', MarketingSuppression::query()->select('email'));
    }

    /**
     * @return array{sent: int, failed: int}|null null se la campagna è già presa in carico
     */
    public function send(MarketingCampaign $campaign): ?array
    {
        // Presa in carico atomica: un doppio click (o lo scheduler insieme a una persona) non spedisce due volte.
        $claimed = MarketingCampaign::query()
            ->whereKey($campaign->id)
            ->whereIn('status', ['draft', 'scheduled'])
            ->update(['status' => 'sending']);

        if ($claimed === 0) {
            return null;
        }

        $campaign->refresh();
        $sent = 0;
        $failed = 0;

        $this->recipients($campaign)->get()->each(function (MarketingSubscriber $subscriber) use ($campaign, &$sent, &$failed): void {
            if (MarketingDelivery::query()->where('campaign_id', $campaign->id)->where('email', $subscriber->email)->exists()) {
                return;
            }

            $trackToken = Str::random(48);
            $delivery = MarketingDelivery::query()->create([
                'campaign_id' => $campaign->id,
                'subscriber_id' => $subscriber->id,
                'email' => $subscriber->email,
                'track_token' => $trackToken,
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            try {
                Mail::to($subscriber->email)->send(new CampaignMail(
                    campaign: $campaign,
                    renderedBody: $campaign->renderBodyFor($subscriber->name, $subscriber->company, $subscriber->email),
                    ctaUrl: filled($campaign->cta_url) ? route('marketing.public.click', $trackToken) : null,
                    openPixelUrl: route('marketing.public.open', $trackToken),
                    unsubscribeUrl: route('marketing.public.unsubscribe.show', ['token' => $subscriber->unsubscribe_token, 'd' => $trackToken]),
                ));
                $sent++;
            } catch (Throwable $exception) {
                $delivery->update(['status' => 'failed', 'error_message' => Str::limit($exception->getMessage(), 490)]);
                $failed++;
            }
        });

        $campaign->update(['status' => 'sent', 'sent_at' => now()]);

        return ['sent' => $sent, 'failed' => $failed];
    }
}
