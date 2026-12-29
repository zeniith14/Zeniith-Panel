<?php

namespace Modules\Subscriptions\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Subscriptions\Models\SubscriptionRenewal;

/** I rinnovi nella cronologia del cliente. */
final class SubscriptionCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'subscriptions.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        return [];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        return SubscriptionRenewal::query()
            ->whereHas('subscription', fn ($query) => $query->where('customer_id', $customer->id))
            ->with('subscription')->latest()->latest('id')->limit($limit)->get()
            ->map(fn (SubscriptionRenewal $renewal): CustomerEvent => new CustomerEvent(
                key: "renewal-{$renewal->id}",
                icon: 'credit-card',
                title: "Abbonamento {$renewal->subscription->number} rinnovato",
                at: $renewal->created_at,
                text: "{$renewal->subscription->name}, dal {$renewal->period_start->format('d/m/Y')} al {$renewal->period_end->format('d/m/Y')}",
                url: route('subscriptions.show', $renewal->subscription_id),
            ));
    }
}
