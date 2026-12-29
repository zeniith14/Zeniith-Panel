<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/** Di nuovo attivo dopo una sospensione o una pausa. */
final class SubscriptionReactivated
{
    use Dispatchable;

    public function __construct(
        public readonly int $subscriptionId,
        public readonly string $number,
        public readonly int $customerId,
        public readonly ?int $customerSiteId = null,
    ) {}
}
