<?php

namespace Modules\Subscriptions\Support;

use App\Contracts\InvoiceDrafter;
use App\Events\SubscriptionExpiring;
use App\Events\SubscriptionRenewed;
use App\Support\LocalDate;
use Illuminate\Support\Facades\DB;
use Modules\Subscriptions\Models\Subscription;

/**
 * Rinnova un abbonamento arrivato a scadenza. Si può rilanciare quante volte
 * si vuole: ogni periodo nasce una volta sola.
 */
final class RenewalService
{
    /** Quanti periodi arretrati si recuperano al massimo in una volta. */
    private const MAX_CATCH_UP = 36;

    /** @return int Periodi rinnovati. */
    public function process(int $subscriptionId): int
    {
        $renewed = 0;

        while ($renewed < self::MAX_CATCH_UP && $this->renewNextPeriod($subscriptionId)) {
            $renewed++;
        }

        $this->closeOrWarn($subscriptionId);

        return $renewed;
    }

    private function renewNextPeriod(int $subscriptionId): bool
    {
        $subscription = DB::transaction(function () use ($subscriptionId): ?Subscription {
            $subscription = Subscription::query()->lockForUpdate()->find($subscriptionId);

            if ($subscription === null || $subscription->status !== 'active'
                || $subscription->next_billing_date->isAfter(LocalDate::today())
                || $subscription->customer->status === 'archived') {
                return null;
            }

            $start = $subscription->next_billing_date;
            $endsOn = $subscription->endsOn();

            if ($endsOn !== null && $start->isAfter($endsOn)) {
                return null;
            }

            $next = $subscription->periodAfter($start);
            $totals = $subscription->storedTotals();

            $renewal = $subscription->renewals()->create([
                'period_start' => $start,
                'period_end' => $next->subDay(),
                'net_total' => $totals->net,
                'gross_total' => $totals->gross,
            ]);

            // Un abbonamento gratuito si rinnova ma non si fattura.
            if (app()->bound(InvoiceDrafter::class) && bccomp($totals->gross, '0', 2) > 0) {
                $renewal->update(['invoice_id' => app(InvoiceDrafter::class)->draft(
                    $subscription->customer,
                    "{$subscription->number} {$subscription->name}: dal {$start->format('d/m/Y')} al {$next->subDay()->format('d/m/Y')}",
                    $totals,
                    LocalDate::today()->addDays($subscription->payment_days),
                    $subscription->auto_issue,
                )]);
            }

            $subscription->update(['next_billing_date' => $next]);

            return $subscription;
        });

        if ($subscription === null) {
            return false;
        }

        SubscriptionRenewed::dispatch($subscription->id, $subscription->number, $subscription->customer_id, $subscription->customer_site_id);

        return true;
    }

    /** Chiude quelli arrivati in fondo e avvisa una volta di quelli che stanno per finire. */
    private function closeOrWarn(int $subscriptionId): void
    {
        $subscription = Subscription::query()->open()->find($subscriptionId);
        $endsOn = $subscription?->endsOn();

        if ($endsOn === null) {
            return;
        }

        if ($endsOn->isBefore(LocalDate::today())) {
            $nothingLeftToBill = $subscription->next_billing_date->isAfter($endsOn);

            // Uno in pausa o sospeso oltre la fine non ha più niente da riprendere.
            if ($nothingLeftToBill || $subscription->status !== 'active') {
                $subscription->update(['status' => 'expired']);
            }

            return;
        }

        if ($subscription->status === 'active'
            && $subscription->expiry_notified_for?->equalTo($endsOn) !== true
            && LocalDate::today()->diffInDays($endsOn) <= $subscription->notice_days) {
            $subscription->update(['expiry_notified_for' => $endsOn]);
            SubscriptionExpiring::dispatch($subscription->id, $subscription->number, $subscription->customer_id, $subscription->customer_site_id);
        }
    }
}
