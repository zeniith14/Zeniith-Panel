<?php

namespace Modules\Marketing\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Marketing\Models\MarketingCampaign;

final class CampaignLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'marketing_campaign';
    }

    public function label(): string
    {
        return 'Campagna Marketing';
    }

    public function find(string $code): ?int
    {
        $code = trim($code);

        return $code === '' ? null : MarketingCampaign::query()->where('code', $code)->value('id');
    }

    public function describe(int $id): ?array
    {
        $campaign = MarketingCampaign::query()->find($id);

        if ($campaign === null) {
            return null;
        }

        return [
            'title' => "{$campaign->code} — {$campaign->name}",
            'url' => route('marketing.campaigns.show', $campaign),
            'customer_id' => null,
        ];
    }
}
