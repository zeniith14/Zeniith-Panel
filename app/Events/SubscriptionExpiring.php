<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** La scadenza si avvicina e non ci sarà rinnovo. */
final class SubscriptionExpiring
{
    use Dispatchable;

    public function __construct(
        public readonly int $subscriptionId,
        public readonly string $number,
        public readonly int $customerId,
        public readonly ?int $customerSiteId = null,
    ) {}
}
