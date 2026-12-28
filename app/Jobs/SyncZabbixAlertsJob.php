<?php

namespace App\Jobs;

use App\Models\CustomerSite;
use App\Models\SystemAlert;
use App\Services\ZabbixApiService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copia i problemi attivi di Zabbix in `system_alerts` (un alert per evento,
 * chiave source_type "zabbix:{sede}" + eventid). I problemi spariti da Zabbix
 * vengono marcati "resolved". Se Zabbix non risponde per una sede, i suoi
 * alert restano com'erano: un guasto del monitoraggio non deve cancellare
 * allarmi reali.
 */
class SyncZabbixAlertsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const LAST_SYNC_CACHE_KEY = 'zabbix.alerts.last_sync';

    /** Mappa la severity Zabbix (0-5) sui livelli di system_alerts. */
    private const SEVERITY = [0 => 'info', 1 => 'info', 2 => 'warning', 3 => 'warning', 4 => 'critical', 5 => 'critical'];

    public int $uniqueFor = 300;

    public int $tries = 1;

    public function handle(ZabbixApiService $zabbix): void
    {
        $failedSites = 0;

        CustomerSite::query()
            ->whereNotNull('zabbix_url')->whereNotNull('zabbix_host_group')
            ->select(['id', 'customer_id', 'name', 'zabbix_url', 'zabbix_auth_token', 'zabbix_host_group', 'updated_at'])
            ->lazyById(50)
            ->each(function (CustomerSite $site) use ($zabbix, &$failedSites): void {
                try {
                    $problems = $zabbix->activeProblemsForSync($site);
                    if ($problems === null) {
                        $failedSites++;

                        return;
                    }
                    $this->syncSite($site, $problems);
                } catch (Throwable $exception) {
                    $failedSites++;
                    Log::warning('Sincronizzazione allarmi Zabbix fallita per una sede.', ['customer_site_id' => $site->id, 'error' => $exception->getMessage()]);
                }
            });

        Cache::forever(self::LAST_SYNC_CACHE_KEY, ['at' => now()->toIso8601String(), 'failed_sites' => $failedSites]);
    }

    /**
     * @param  list<array<string, mixed>>  $problems
     */
    private function syncSite(CustomerSite $site, array $problems): void
    {
        $sourceType = "zabbix:{$site->id}";
        $seen = [];

        foreach ($problems as $problem) {
            $eventId = (int) ($problem['eventid'] ?? 0);
            if ($eventId === 0) {
                continue;
            }
            $seen[] = $eventId;

            $attributes = [
                'severity' => self::SEVERITY[(int) ($problem['severity'] ?? 0)] ?? 'info',
                'title' => (string) ($problem['name'] ?? 'Problema Zabbix'),
                'message' => "Zabbix ({$site->name}): ".($problem['name'] ?? ''),
            ];
            $existing = SystemAlert::query()->where(['source_type' => $sourceType, 'source_id' => $eventId])->first();

            // Un alert chiuso a mano non viene riaperto dal job: si aggiornano solo quelli ancora aperti.
            if ($existing === null) {
                SystemAlert::query()->create([
                    ...$attributes,
                    'source_type' => $sourceType,
                    'source_id' => $eventId,
                    'customer_id' => $site->customer_id,
                    'status' => 'open',
                    'detected_at' => isset($problem['clock']) ? now()->setTimestamp((int) $problem['clock']) : now(),
                ]);
            } elseif ($existing->status === 'open') {
                $existing->update($attributes);
            }
        }

        SystemAlert::query()
            ->where('source_type', $sourceType)->where('status', 'open')
            ->whereNotIn('source_id', $seen)
            ->update(['status' => 'resolved', 'resolved_at' => now()]);
    }
}
