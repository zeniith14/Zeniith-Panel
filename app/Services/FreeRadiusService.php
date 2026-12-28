<?php

namespace App\Services;

use App\Models\CustomerSite;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Integrazione FreeRADIUS in sola lettura.
 *
 * Legge lo stato delle sessioni PPPoE dalla tabella radacct.
 * Non esegue INSERT, UPDATE o DELETE sul database FreeRADIUS.
 */
class FreeRadiusService
{
    public function getSessionStatus(?CustomerSite $site): array
    {
        if (! $site?->radius_username) {
            return $this->notConfigured();
        }

        if (! config('freeradius.enabled', false)) {
            return [
                'is_configured' => false,
                'message' => 'Integrazione FreeRADIUS disabilitata.',
            ];
        }

        try {
            $session = DB::connection(config('freeradius.connection', 'freeradius'))
                ->table('radacct')
                ->select([
                    'username',
                    'acctsessionid',
                    'nasipaddress',
                    'framedipaddress',
                    'acctstarttime',
                    'acctstoptime',
                    'acctsessiontime',
                    'acctinputoctets',
                    'acctoutputoctets',
                    'callingstationid',
                    'acctterminatecause',
                ])
                ->where('username', $site->radius_username)
                ->whereNull('acctstoptime')
                ->orderByDesc('acctstarttime')
                ->first();

            if (! $session) {
                return [
                    'is_configured' => true,
                    'session_status' => 'offline',
                    'ip_assigned' => null,
                    'session_uptime' => null,
                    'data_usage_gb' => 0,
                    'last_check' => now()->toDateTimeString(),
                    'message' => 'Nessuna sessione PPPoE attiva.',
                ];
            }

            $inputBytes = (int) ($session->acctinputoctets ?? 0);
            $outputBytes = (int) ($session->acctoutputoctets ?? 0);
            $totalBytes = $inputBytes + $outputBytes;

            return [
                'is_configured' => true,
                'session_status' => 'active',
                'ip_assigned' => $session->framedipaddress,
                'session_uptime' => $this->formatDuration(
                    (int) ($session->acctsessiontime ?? 0)
                ),
                'data_usage_gb' => round(
                    $totalBytes / 1024 / 1024 / 1024,
                    2
                ),
                'nas_ip' => $session->nasipaddress,
                'calling_station_id' => $session->callingstationid,
                'session_id' => $session->acctsessionid,
                'started_at' => $session->acctstarttime,
                'last_check' => now()->toDateTimeString(),
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'is_configured' => true,
                'session_status' => 'error',
                'ip_assigned' => null,
                'session_uptime' => null,
                'data_usage_gb' => 0,
                'last_check' => now()->toDateTimeString(),
                'message' => 'Impossibile leggere il database FreeRADIUS.',
            ];
        }
    }

    /**
     * Stato della connessione PPPoE di una sede in una forma semplice, pensata
     * per l'assistente vocale: collegata (da quanti minuti), scollegata (da
     * quando e con quale causa di chiusura) oppure sconosciuta.
     *
     * "Sconosciuta" quando non si può dire la verità: nessuna username RADIUS,
     * integrazione spenta, database non raggiungibile, username mai vista, o
     * una sessione aperta che non si aggiorna da ore (residuo di un riavvio
     * del NAS). Meglio non dire niente che dire una cosa sbagliata al cliente.
     *
     * @return array{status: 'online'|'offline'|'unknown', online_minutes: int|null, offline_minutes: int|null, offline_since: string|null, terminate_cause: string|null}
     */
    public function getConnectionReport(?CustomerSite $site): array
    {
        $report = [
            'status' => 'unknown',
            'online_minutes' => null,
            'offline_minutes' => null,
            'offline_since' => null,
            'terminate_cause' => null,
        ];

        if (! $site?->radius_username || ! config('freeradius.enabled', false)) {
            return $report;
        }

        try {
            $sessions = fn () => DB::connection(config('freeradius.connection', 'freeradius'))
                ->table('radacct')
                ->where('username', $site->radius_username);

            $open = $sessions()
                ->select(['acctstarttime', 'acctupdatetime'])
                ->whereNull('acctstoptime')
                ->orderByDesc('acctstarttime')
                ->first();

            if ($open) {
                $stale = $open->acctupdatetime !== null
                    && $this->minutesSince($open->acctupdatetime) > (int) config('freeradius.stale_after_minutes', 120);

                if ($stale) {
                    return $report;
                }

                return [...$report, 'status' => 'online', 'online_minutes' => $this->minutesSince($open->acctstarttime)];
            }

            $last = $sessions()
                ->select(['acctstoptime', 'acctterminatecause'])
                ->whereNotNull('acctstoptime')
                ->orderByDesc('acctstoptime')
                ->first();

            if (! $last) {
                return $report;
            }

            return [
                ...$report,
                'status' => 'offline',
                'offline_minutes' => $this->minutesSince($last->acctstoptime),
                'offline_since' => Carbon::parse($last->acctstoptime, config('freeradius.timezone', 'Europe/Rome'))->toIso8601String(),
                'terminate_cause' => filled($last->acctterminatecause) ? (string) $last->acctterminatecause : null,
            ];
        } catch (Throwable $e) {
            report($e);

            return $report;
        }
    }

    public function isEnabled(): bool
    {
        return (bool) config('freeradius.enabled', false);
    }

    /**
     * Sessioni PPPoE ancora aperte per una username (lettura da radacct).
     * `stale` segnala una sessione senza aggiornamenti da troppo tempo: di solito
     * è un residuo di un riavvio del NAS e non prova che la linea sia collegata.
     *
     * @return Collection<int, array<string, mixed>>
     *
     * @throws Throwable
     */
    public function activeSessionsForUsername(string $username): Collection
    {
        $staleAfter = (int) config('freeradius.stale_after_minutes', 120);

        return $this->radacct()
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->orderByDesc('acctstarttime')
            ->limit(20)
            ->get()
            ->map(fn (object $row) => [
                ...$this->sessionRow($row),
                'stale' => $row->acctupdatetime !== null && $this->minutesSince($row->acctupdatetime) > $staleAfter,
            ]);
    }

    /**
     * Sessioni di una username a partire da una data, dalla più recente.
     *
     * @return Collection<int, array<string, mixed>>
     *
     * @throws Throwable
     */
    public function sessionsForUsernameFrom(string $username, Carbon $from, int $limit = 1000): Collection
    {
        return $this->radacct()
            ->where('username', $username)
            ->where('acctstarttime', '>=', $from->format('Y-m-d H:i:s'))
            ->orderByDesc('acctstarttime')
            ->limit($limit)
            ->get()
            ->map(fn (object $row) => $this->sessionRow($row));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $sessions
     * @return array{count: int, duration: int, download: int, upload: int, total: int}
     */
    public function sessionTotals(Collection $sessions): array
    {
        $download = (int) $sessions->sum('download');
        $upload = (int) $sessions->sum('upload');

        return [
            'count' => $sessions->count(),
            'duration' => (int) $sessions->sum('duration'),
            'download' => $download,
            'upload' => $upload,
            'total' => $download + $upload,
        ];
    }

    private function radacct(): Builder
    {
        return DB::connection(config('freeradius.connection', 'freeradius'))->table('radacct');
    }

    /**
     * Una riga radacct in una forma stabile: "download" è ciò che riceve il cliente
     * (acctoutputoctets dal punto di vista del NAS), "upload" ciò che invia.
     *
     * @return array<string, mixed>
     */
    private function sessionRow(object $row): array
    {
        $download = (int) ($row->acctoutputoctets ?? 0);
        $upload = (int) ($row->acctinputoctets ?? 0);

        return [
            'username' => $row->username ?? null,
            'nas_ip' => $row->nasipaddress ?? null,
            'framed_ip' => $row->framedipaddress ?: null,
            'started_at' => $row->acctstarttime ?? null,
            'stopped_at' => $row->acctstoptime ?? null,
            'duration' => (int) ($row->acctsessiontime ?? 0),
            'download' => $download,
            'upload' => $upload,
            'total' => $download + $upload,
            'terminate_cause' => filled($row->acctterminatecause ?? null) ? (string) $row->acctterminatecause : null,
            'calling_station_id' => $row->callingstationid ?? null,
        ];
    }

    /** Minuti trascorsi da una data di radacct (senza fuso: ora locale del server RADIUS). */
    private function minutesSince(?string $datetime): ?int
    {
        if (blank($datetime)) {
            return null;
        }

        return max(0, (int) floor(
            Carbon::parse($datetime, config('freeradius.timezone', 'Europe/Rome'))->diffInMinutes(now(), false)
        ));
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $parts = [];

        if ($days > 0) {
            $parts[] = $days.'g';
        }

        if ($hours > 0) {
            $parts[] = $hours.'h';
        }

        $parts[] = $minutes.'m';

        return implode(' ', $parts);
    }

    private function notConfigured(): array
    {
        return [
            'is_configured' => false,
            'message' => 'Nessuna username RADIUS configurata per il cliente.',
        ];
    }
}
