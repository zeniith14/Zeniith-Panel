<?php

namespace Modules\Subscriptions\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Subscriptions\Support\RenewalService;

class RenewSubscriptionJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $subscriptionId) {}

    public function handle(RenewalService $renewals): void
    {
        $renewals->process($this->subscriptionId);
    }
}
