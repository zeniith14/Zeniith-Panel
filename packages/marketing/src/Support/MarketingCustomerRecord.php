<?php

namespace Modules\Marketing\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Marketing\Models\MarketingDelivery;
use Modules\Marketing\Models\MarketingSubscriber;

/** Liste e campagne marketing nella scheda cliente. */
final class MarketingCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'marketing.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $activeLists = MarketingSubscriber::query()
            ->where('customer_id', $customer->id)
            ->where('status', 'subscribed')
            ->count();

        if ($activeLists === 0) {
            return [];
        }

        return [new CustomerCounter(
            label: 'Liste Marketing',
            icon: 'trending-up',
            count: $activeLists,
            url: route('marketing.lists.index'),
            order: 80,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from MarketingDelivery::query()
            ->whereHas('subscriber', fn ($q) => $q->where('customer_id', $customer->id))
            ->with('campaign:id,code,name')
            ->latest('sent_at')
            ->limit($limit)
            ->get()
            ->map(function (MarketingDelivery $delivery): CustomerEvent {
                $state = match (true) {
                    $delivery->unsubscribed_at !== null => 'Disiscritto',
                    $delivery->clicked_at !== null => 'Aperto e cliccato',
                    $delivery->opened_at !== null => 'Aperto',
                    $delivery->status === 'failed' => 'Invio fallito',
                    default => 'Inviato',
                };

                return new CustomerEvent(
                    key: "mkt-delivery-{$delivery->id}",
                    icon: 'trending-up',
                    title: "Campagna {$delivery->campaign->code} — {$delivery->campaign->name}",
                    at: $delivery->sent_at,
                    text: "{$delivery->email} · {$state}",
                    url: route('marketing.campaigns.show', $delivery->campaign_id),
                );
            });
    }
}
