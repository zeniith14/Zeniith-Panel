<?php

namespace Modules\Marketing\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Marketing\Mail\AutomationMail;
use Modules\Marketing\Models\MarketingAutomation;
use Modules\Marketing\Models\MarketingSubscriber;
use Modules\Marketing\Models\MarketingSuppression;
use Throwable;

/**
 * Spedisce i passi in scadenza delle sequenze accese. Riguardano solo chi si è
 * iscritto da quando la sequenza è accesa: accenderne una non scrive a tutti i
 * vecchi contatti.
 */
class RunAutomations extends Command
{
    protected $signature = 'marketing:automate';

    protected $description = 'Invia le email automatiche in scadenza.';

    public function handle(): int
    {
        $sent = 0;
        foreach (MarketingAutomation::query()->whereNotNull('active_since')->with('steps')->get() as $automation) {
            foreach ($automation->steps as $step) {
                $subscribers = MarketingSubscriber::query()->where('list_id', $automation->list_id)->where('status', 'subscribed')
                    ->where('created_at', '>=', $automation->active_since)
                    ->where('created_at', '<=', now()->subDays($step->delay_days))
                    ->whereNotIn('email', MarketingSuppression::query()->select('email'))
                    ->whereNotIn('id', DB::table('marketing_automation_sends')->select('subscriber_id')->where('step_id', $step->id))
                    ->limit(200)->get();
                foreach ($subscribers as $subscriber) {
                    // La riga si scrive prima di spedire: due esecuzioni insieme non scrivono due volte.
                    if (! DB::table('marketing_automation_sends')->insertOrIgnore(['step_id' => $step->id, 'subscriber_id' => $subscriber->id, 'created_at' => now(), 'updated_at' => now()])) {
                        continue;
                    }
                    try {
                        $body = str_replace('{nome}', (string) $subscriber->name, $step->body);
                        Mail::to($subscriber->email)->send(new AutomationMail($step->subject, $body, route('marketing.public.unsubscribe.show', ['token' => $subscriber->unsubscribe_token])));
                        $sent++;
                    } catch (Throwable $exception) {
                        report($exception);
                        DB::table('marketing_automation_sends')->where('step_id', $step->id)->where('subscriber_id', $subscriber->id)->update(['status' => 'failed']);
                    }
                }
            }
        }
        $this->info("Email inviate: {$sent}");

        return self::SUCCESS;
    }
}
