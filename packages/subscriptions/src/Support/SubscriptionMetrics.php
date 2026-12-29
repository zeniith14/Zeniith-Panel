<?php

namespace Modules\Subscriptions\Support;

use App\Support\LocalDate;
use Modules\Subscriptions\Models\Subscription;

/**
 * Ricavo ricorrente, scadenze e sospesi. Le somme si fanno in PHP con numeri
 * decimali esatti: quelle di SQLite passano dai float.
 */
final class SubscriptionMetrics
{
    /** @return array{mrr: string, arr: string, active: int, expiring: int, suspended: int} */
    public function summary(): array
    {
        $mrr = $arr = '0';
        $active = $expiring = 0;

        foreach (Subscription::query()->where('status', 'active')->with('taxSummaries')->withCount('renewals')->lazyById() as $subscription) {
            $net = $subscription->taxSummaries->reduce(fn (string $sum, $row): string => bcadd($sum, (string) $row->taxable_total, 2), '0');
            $mrr = bcadd($mrr, bcdiv($net, (string) $subscription->months(), 6), 6);
            $arr = bcadd($arr, bcdiv(bcmul($net, '12', 2), (string) $subscription->months(), 6), 6);
            $active++;

            // "In scadenza" entro 30 giorni: la prossima fattura o la fine del contratto.
            $date = $subscription->end_date
                ?? (! $subscription->auto_renew && $subscription->renewals_count > 0 ? $subscription->next_billing_date->subDay() : $subscription->next_billing_date);
            $expiring += $date->lessThanOrEqualTo(LocalDate::today()->addDays(30)) ? 1 : 0;
        }

        return [
            'mrr' => bcround($mrr, 2),
            'arr' => bcround($arr, 2),
            'active' => $active,
            'expiring' => $expiring,
            'suspended' => Subscription::query()->where('status', 'suspended')->count(),
        ];
    }
}
