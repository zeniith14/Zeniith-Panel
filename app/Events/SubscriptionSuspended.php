<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Sospeso: chi fornisce il servizio può fermarlo. */
final class SubscriptionSuspended
{
    use Dispatchable;

    public function __construct(
        public readonly int $subscriptionId,
        public readonly string $number,
        public readonly int $customerId,
        public readonly ?int $customerSiteId = null,
    ) {}
}
