<?php

namespace Modules\Subscriptions\Console;

use App\Support\LocalDate;
use Illuminate\Console\Command;
use Modules\Subscriptions\Jobs\RenewSubscriptionJob;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Support\RenewalService;

class RenewSubscriptions extends Command
{
    protected $signature = 'subscriptions:renew {--sync : Esegue subito invece di usare la coda}';

    protected $description = 'Rinnova gli abbonamenti in scadenza e prepara le bozze di fattura';

    public function handle(RenewalService $renewals): int
    {
        $count = 0;

        // Si guardano anche quelli non ancora da rinnovare che possono finire o stare per finire.
        $due = Subscription::query()->open()->where(fn ($query) => $query
            ->whereDate('next_billing_date', '<=', LocalDate::today())
            ->orWhereNotNull('end_date')
            ->orWhere('auto_renew', false));

        foreach ($due->lazyById() as $subscription) {
            // Subito: un errore su un abbonamento non deve fermare gli altri.
            $this->option('sync')
                ? rescue(fn (): int => $renewals->process($subscription->id))
                : RenewSubscriptionJob::dispatch($subscription->id);
            $count++;
        }

        $this->info("Abbonamenti controllati: {$count}.");

        return self::SUCCESS;
    }
}
