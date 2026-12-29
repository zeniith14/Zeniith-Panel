<?php

namespace Modules\Subscriptions\Support;

use App\Models\Customer;
use App\Support\CustomerExtensions\CustomerExtension;
use Modules\Subscriptions\Models\Subscription;

/** La sezione "Abbonamenti" della scheda cliente. */
final class SubscriptionCustomerExtension extends CustomerExtension
{
    public function tab(Customer $customer): ?array
    {
        if (auth()->user()?->can('subscriptions.view') !== true) {
            return null;
        }

        $subscriptions = Subscription::query()->where('customer_id', $customer->id)->with('taxSummaries')->orderBy('next_billing_date')->get();

        return [
            'key' => 'subscriptions',
            'label' => 'Abbonamenti',
            'count' => $subscriptions->filter->isOpen()->count(),
            'view' => 'subscriptions::customer-tab',
            'data' => ['subscriptions' => $subscriptions, 'customer' => $customer],
        ];
    }
}
