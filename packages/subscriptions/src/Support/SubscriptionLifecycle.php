<?php

namespace Modules\Subscriptions\Support;

use App\Events\SubscriptionCancelled;
use App\Events\SubscriptionReactivated;
use App\Events\SubscriptionSuspended;
use App\Support\LocalDate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Subscriptions\Models\Subscription;

/** Pausa, sospensione, ripresa e disdetta. */
final class SubscriptionLifecycle
{
    /** @var array<string, array{from: list<string>, to: string}> */
    private const ACTIONS = [
        'pause' => ['from' => ['active'], 'to' => 'paused'],
        'suspend' => ['from' => ['active', 'paused'], 'to' => 'suspended'],
        'resume' => ['from' => ['paused', 'suspended'], 'to' => 'active'],
        'cancel' => ['from' => ['active', 'paused', 'suspended'], 'to' => 'cancelled'],
    ];

    public function apply(Subscription $subscription, string $action): void
    {
        $rule = self::ACTIONS[$action] ?? throw new InvalidArgumentException('Operazione sconosciuta.');

        $subscription = DB::transaction(function () use ($subscription, $action, $rule): Subscription {
            $current = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! in_array($current->status, $rule['from'], true)) {
                throw new InvalidArgumentException('Operazione non possibile con lo stato attuale.');
            }

            $changes = ['status' => $rule['to']];

            // I periodi passati in pausa o in sospensione non si fatturano.
            if ($action === 'resume') {
                $next = $current->next_billing_date;

                while ($next->isBefore(LocalDate::today())) {
                    $next = $current->periodAfter($next);
                }

                $changes['next_billing_date'] = $next;
            }

            $current->update($changes);

            return $current;
        });

        $event = match ($action) {
            'suspend' => SubscriptionSuspended::class,
            'resume' => SubscriptionReactivated::class,
            'cancel' => SubscriptionCancelled::class,
            default => null,
        };

        $event !== null && $event::dispatch($subscription->id, $subscription->number, $subscription->customer_id, $subscription->customer_site_id);
    }
}
