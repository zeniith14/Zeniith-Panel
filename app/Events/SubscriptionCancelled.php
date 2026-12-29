<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Disdetto. */
final class SubscriptionCancelled
{
    use Dispatchable;

    public function __construct(
        public readonly int $subscriptionId,
        public readonly string $number,
        public readonly int $customerId,
        public readonly ?int $customerSiteId = null,
    ) {}
}
