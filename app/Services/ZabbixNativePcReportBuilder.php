<?php

namespace App\Services;

use App\Models\Customer;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class ZabbixNativePcReportBuilder
{
    public function __construct(private readonly ZabbixApiService $zabbix) {}

    /**
     * @return array{period: array{from: string, to: string}, pcs: list<array<string, mixed>>, totals: array<string, int>}
     */
    public function build(Customer $customer, CarbonInterface $from, CarbonInterface $to): array
    {
        $pcs = [];

        foreach ($customer->sites as $site) {
            if (! $site->zabbix_url || ! $site->zabbix_host_group) {
                continue;
            }

            $hosts = collect($this->zabbix->findAllHostsInGroup($site))
                ->reject(fn (array $host): bool => (bool) ($host['is_network_device'] ?? false))
                // "[SERVER]" nel nome (richiesto esplicitamente, 17/09/2026):
                // il report è "solo PC" per ambito attuale (vedi
                // docs/NUOVO_SISTEMA_REPORT_ZABBIX.md) - un host rinominato
                // così in Zabbix è un server vero, non rilevabile dal solo
                // tipo di interfaccia (usa comunque l'agente Zabbix come un
                // PC), quindi va escluso per convenzione di nome.
                ->reject(fn (array $host): bool => str_contains(strtoupper((string) ($host['name'] ?? '')), '[SERVER]'))
                ->values();

            if ($hosts->isEmpty()) {
                continue;
            }

            $sessionEvents = collect($this->zabbix->findWindowsSessionEventsForGroup($site, $from, $to))
                ->groupBy('Computer');
            $systemEvents = collect($this->zabbix->findWindowsSystemEventsForGroup($site, $from, $to))
                ->groupBy('Computer');
            $activityHours = $this->zabbix->findActivityHoursForGroup($site, $from, $to);
            // Media REALE di CPU/RAM sul periodo (richiesto esplicitamente,
            // 18/09/2026: "che la prende Zabbix, non noi") - dai trend che
            // Zabbix stesso calcola, non dall'ultimo valore istantaneo.
            $averageCpuRam = $this->zabbix->findAverageCpuRamForGroup($site, $from, $to);

            foreach ($hosts as $host) {
                $hostname = (string) ($host['host'] ?: $host['name']);
                $visibleName = (string) ($host['name'] ?: $host['host']);
                $hostAliases = collect([$hostname, $visibleName])->filter()->unique()->values();
                $events = $hostAliases
                    ->flatMap(fn (string $hostAlias): array => $sessionEvents->get($hostAlias, collect())->all())
                    ->concat($hostAliases->flatMap(fn (string $hostAlias): array => $systemEvents->get($hostAlias, collect())->all()))
                    ->values();
                $hostId = (string) ($host['hostid'] ?? '');
                $metrics = $host['metrics'] ?? [];
                // L'ultimo valore istantaneo resta come fallback quando
                // Zabbix non ha (ancora) trend per questo host - mai
                // sostituire un dato reale con null solo perché la media
                // non è disponibile.
                if (isset($averageCpuRam[$hostId]['cpu_used_percent'])) {
                    $metrics['cpu_used_percent'] = $averageCpuRam[$hostId]['cpu_used_percent'];
                }
                if (isset($averageCpuRam[$hostId]['ram_used_percent'])) {
                    $metrics['ram_used_percent'] = $averageCpuRam[$hostId]['ram_used_percent'];
                }
                $hasTelemetry = ! (bool) ($metrics['no_telemetry'] ?? false);
                $updates = $this->updatesSummary($metrics);
                $network = $this->networkSummary($metrics);
                $activity = $activityHours[$hostId] ?? null;
                $activeUnlockedHoursDaily = $hasTelemetry ? $this->dailyActiveUnlockedHours($events, $activity, $from, $to) : [];
                $activeUnlockedHours = $hasTelemetry ? $this->activeUnlockedHours($events, $activity, $from, $to) : null;

                if ($activeUnlockedHoursDaily !== []) {
                    $dailyHours = collect($activeUnlockedHoursDaily)
                        ->pluck('hours')
                        ->filter(fn (mixed $hours): bool => is_numeric($hours));

                    $activeUnlockedHours = $dailyHours->isEmpty()
                        ? null
                        : round((float) $dailyHours->sum(), 1);
                }

                $pcs[] = [
                    'site_id' => $site->id,
                    'site_name' => $site->name,
                    'host_id' => $hostId,
                    'technical_hostname' => $hostname,
                    'ip_dns' => $this->hostAddress($host),
                    'habitual_user' => $this->habitualUser($events, $visibleName, $hostname),
                    'score' => $hasTelemetry ? $this->score($metrics) : null,
                    'updates' => $updates,
                    'network' => $network,
                    'active_unlocked_hours' => $activeUnlockedHours,
                    'active_unlocked_hours_daily' => $activeUnlockedHoursDaily,
                    'data_quality' => $this->dataQuality($hasTelemetry, $updates, $network, $activeUnlockedHours, $activeUnlockedHoursDaily, $events),
                    'raw' => [
                        'metrics' => $metrics,
                        'activity' => $activity,
                    ],
                ];
            }
        }

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'pcs' => $pcs,
            'totals' => [
                'pcs' => count($pcs),
            ],
        ];
    }

    /**
     * @param  array{status: string}  $updates
     * @param  array{status: string}  $network
     * @param  list<array<string, mixed>>  $dailyHours
     * @return array{status: string, label: string, reasons: list<string>}
     */
    /**
     * @param  iterable<array<string, mixed>>  $events
     */
    private function dataQuality(bool $hasTelemetry, array $updates, array $network, mixed $activeUnlockedHours, array $dailyHours, iterable $events = []): array
    {
        if (! $hasTelemetry) {
            return [
                'status' => 'unavailable',
                'label' => 'Dati non disponibili',
                'reasons' => ['Il monitoraggio non ha ancora ricevuto dati utili per questo PC.'],
                // Nessuna colonna specifica: manca ogni dato per questo PC,
                // quindi resta "non disponibile" indipendentemente da quali
                // colonne il report ha scelto di mostrare (vedi
                // UpdateZabbixMonitoringReport, che tratta lo status
                // 'unavailable' come sempre rilevante).
                'reason_columns' => [],
            ];
        }

        $reasons = [];
        // Colonna (o colonne) del report a cui ogni motivo si riferisce -
        // usato da UpdateZabbixMonitoringReport per decidere se un PC va
        // nei "dati parziali" SOLO in base alle colonne che l'operatore ha
        // scelto di mostrare (richiesto esplicitamente, 22/09/2026: un PC
        // con "Ore attive non disponibili" non deve finire tra i parziali
        // se la colonna Ore attive non è nemmeno selezionata in quel
        // report).
        $reasonColumns = [];

        if (($updates['status'] ?? 'unknown') === 'unknown') {
            $reasons[] = 'Aggiornamenti Windows non disponibili.';
            $reasonColumns[] = ['updates'];
        }

        if (($network['status'] ?? 'unknown') === 'unknown') {
            $reasons[] = 'Velocita rete non disponibile.';
            $reasonColumns[] = ['network'];
        }

        if (! is_numeric($activeUnlockedHours)) {
            $reasons[] = 'Ore attive non disponibili.';
            $reasonColumns[] = ['hours'];
        } elseif ((float) $activeUnlockedHours >= 700) {
            $reasons[] = 'Ore attive stimate: mancano eventi lock/unlock affidabili.';
            $reasonColumns[] = ['hours'];
        }

        if ($dailyHours === []) {
            $reasons[] = 'Dettaglio giornaliero ore attive non disponibile.';
            $reasonColumns[] = ['hours'];
        }

        // Ore attive derivate dagli eventi di sessione (login/lock/unlock):
        // nessun evento ricevuto significa dato mancante, non "0 ore".
        $hasSessionEvent = collect($events)->contains(
            fn (array $event): bool => in_array($event['Type'] ?? null, ['login', 'logout', 'lock', 'unlock', 'forced_logoff_marker'], true),
        );
        if (! $hasSessionEvent) {
            $reasons[] = 'Nessun evento di sessione (login/logout) ricevuto.';
            $reasonColumns[] = ['hours'];
        }

        if ($reasons !== []) {
            return [
                'status' => 'partial',
                'label' => 'Dati parziali',
                'reasons' => $reasons,
                'reason_columns' => $reasonColumns,
            ];
        }

        return [
            'status' => 'complete',
            'label' => 'Dati completi',
            'reasons' => [],
            'reason_columns' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $host
     */
    private function hostAddress(array $host): ?string
    {
        $interface = collect($host['interfaces'] ?? [])
            ->first(fn (array $interface): bool => filled($interface['ip'] ?? null) || filled($interface['dns'] ?? null));

        if (! is_array($interface)) {
            return null;
        }

        return filled($interface['ip'] ?? null)
            ? (string) $interface['ip']
            : (string) $interface['dns'];
    }

    private function habitualUser(iterable $events, ?string $visibleName = null, ?string $technicalHostname = null): ?string
    {
        $counts = collect($events)
            ->whereIn('Type', ['login', 'unlock'])
            ->pluck('User')
            ->filter()
            ->countBy()
            ->sortDesc();

        $eventUser = $counts->keys()->first();
        if (filled($eventUser)) {
            return (string) $eventUser;
        }

        $visibleName = filled($visibleName) ? trim((string) $visibleName) : null;
        $technicalHostname = filled($technicalHostname) ? trim((string) $technicalHostname) : null;

        if ($visibleName !== null && strcasecmp($visibleName, (string) $technicalHostname) !== 0) {
            return $visibleName;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return array{status: string, negotiated_speed: string|null, adapter_max_speed: string|null, connection_type: string, detail: string|null}
     */
    private function networkSummary(array $metrics): array
    {
        $speed = $metrics['network_link_speed'] ?? $metrics['network_speed'] ?? null;
        $adapterMaxSpeed = $metrics['network_adapter_max_speed'] ?? null;
        $mbps = $this->speedToMbps(is_string($speed) ? $speed : null);
        $adapterMaxMbps = $this->speedToMbps(is_string($adapterMaxSpeed) ? $adapterMaxSpeed : null);

        // WiFi (richiesto esplicitamente, 17/09/2026): mai valutato con le
        // soglie verde/giallo/rosso pensate per un collegamento cablato -
        // un colore proprio (blu) e il testo "WiFi" al posto del numero in
        // Mbps, per distinguerlo subito da un problema di cavo/switch.
        if ((bool) ($metrics['network_is_wifi'] ?? false)) {
            return [
                'status' => 'blue',
                'negotiated_speed' => 'WiFi',
                'adapter_max_speed' => is_string($adapterMaxSpeed) ? $adapterMaxSpeed : null,
                'connection_type' => 'wifi',
                'detail' => 'Collegamento WiFi rilevato ('.($speed ?? 'velocità non disponibile').').',
            ];
        }

        $status = match (true) {
            $mbps === null => 'unknown',
            $mbps >= 1000 => 'green',
            $mbps >= 100 => 'yellow',
            default => 'red',
        };

        return [
            'status' => $status,
            'negotiated_speed' => is_string($speed) ? $speed : null,
            'adapter_max_speed' => is_string($adapterMaxSpeed) ? $adapterMaxSpeed : null,
            'connection_type' => 'ethernet',
            'detail' => $this->networkDetail($mbps, $adapterMaxMbps),
        ];
    }

    private function networkDetail(?float $linkMbps, ?float $adapterMaxMbps): ?string
    {
        if ($linkMbps === null || $linkMbps >= 1000) {
            return null;
        }

        if ($adapterMaxMbps !== null && $adapterMaxMbps > $linkMbps) {
            return 'La scheda supporta velocita superiori, ma il link effettivo e piu basso: verificare cavo, porta o switch.';
        }

        if ($adapterMaxMbps !== null && $adapterMaxMbps <= $linkMbps) {
            return 'Il link e coerente con il limite della scheda di rete installata.';
        }

        return 'Velocita effettiva sotto 1 Gbps; capacita massima della scheda non rilevata dal monitoraggio.';
    }

    /**
     * Colonna "Aggiornamenti" (richiesto esplicitamente, 17/09/2026):
     * rosso se c'e' almeno un aggiornamento Critical/Important (gravita'
     * Microsoft), arancione per tutto il resto in sospeso (Moderate/Low/
     * senza gravita' - di norma driver e componenti facoltativi), verde
     * se la lista e' vuota (PC aggiornato). 'unknown' solo quando il dato
     * non e' mai arrivato (null, diverso da lista vuota) - non lo stesso
     * di "nessun aggiornamento in sospeso".
     *
     * @param  array<string, mixed>  $metrics
     * @return array{status: string, pending_count: int, detail: string, items: list<array{title: string, severity: string|null, kb: string|null}>}
     */
    private function updatesSummary(array $metrics): array
    {
        $pending = $metrics['windows_updates_pending'] ?? null;

        if ($pending === null) {
            return [
                'status' => 'unknown',
                'pending_count' => 0,
                'detail' => 'Dato sugli aggiornamenti Windows non disponibile per questo PC.',
                'items' => [],
            ];
        }

        $criticalSeverities = ['critical', 'important'];
        $hasCritical = collect($pending)->contains(
            fn (array $item): bool => in_array(strtolower((string) ($item['severity'] ?? '')), $criticalSeverities, true),
        );

        $status = match (true) {
            $pending === [] => 'green',
            $hasCritical => 'red',
            default => 'orange',
        };

        // Mai un'affermazione assoluta ("nessun aggiornamento", punto) -
        // richiesto esplicitamente, 18/09/2026: "non dobbiamo mai dare
        // la conferma al 100%... può capitare che qualcosa sfugga" - un
        // dato è sempre relativo all'ultima scansione ricevuta, non una
        // garanzia sullo stato reale del PC in questo istante.
        $detail = match (true) {
            $pending === [] => 'Nella scansione più recente non sono emersi aggiornamenti Windows in sospeso.',
            $hasCritical => count($pending).' aggiornamento/i risultati in sospeso nella scansione più recente, almeno uno critico/importante.',
            default => count($pending).' aggiornamento/i facoltativo/i risultati in sospeso nella scansione più recente; non emergono aggiornamenti critici nei dati ricevuti.',
        };

        return [
            'status' => $status,
            'pending_count' => count($pending),
            'detail' => $detail,
            'items' => $pending,
        ];
    }

    /**
     * Ore attive REALI nel periodo: durata del periodo meno ogni
     * intervallo in cui il PC non era davvero "sul desktop e in uso" -
     * spento/sospeso, bloccato (4800/4801) o senza nessuno collegato dopo
     * un logout (4647/4624, Security log) - richiesto esplicitamente
     * (17/09/2026: "anche le ore deve leggere gli ID, non creare una
     * stima" / "da quando accede al pc... fino a quando non succede
     * qualcosa").
     *
     * Lo spegnimento/sospensione viene letto dagli eventi nativi
     * (6005/6006/6008/1074/41/42/1, System log) quando questo PC ne ha
     * già generato almeno uno nel periodo; PRIMA che il PC si riavvii
     * almeno una volta dopo l'installazione dell'item (18/09/2026: tutti
     * i 23 PC segnalati "dati parziali" perché nessuno si era ancora
     * riavviato), si ripiega sul trigger Zabbix "not available" -
     * anch'esso un dato reale (storico di disponibilità dell'agente), non
     * una stima inventata, solo meno preciso del taglio esatto by-evento.
     * Senza NESSUna delle due fonti => null, mai inventare un dato.
     *
     * Bug reale corretto il 18/09/2026 ("non è possibile che uno abbia
     * 415 ore" su un report iniziato il 1 settembre con item Zabbix
     * attivati solo dal 17): il conteggio partiva sempre dal primo del
     * mese, quindi i giorni PRIMA che l'item esistesse (nessun evento
     * arrivato, non "PC sempre acceso") venivano contati come 24h piene
     * di lavoro per default. Stesso bug ricomparso lo stesso giorno per
     * il solo item Security (senza System): un PC con SOLO eventi di
     * blocco/logout da metà mese mostrava comunque "24,0h" per i giorni
     * precedenti, perché il trigger di disponibilità copre l'intero
     * periodo ma non sa che i dati di blocco mancano - qualsiasi evento
     * disponibile (non solo di accensione/spegnimento) sposta in avanti
     * l'inizio del conteggio.
     *
     * @param  iterable<array<string, mixed>>  $events
     * @param  array<string, mixed>|null  $activity
     */
    private function activeUnlockedHours(iterable $events, ?array $activity, CarbonInterface $from, CarbonInterface $to): ?float
    {
        $events = collect($events)->all();

        if (! $this->hasPowerEvents($events) && $activity === null) {
            return null;
        }

        $periodStart = $events !== []
            ? $this->effectivePeriodStart($events, $from)
            : Carbon::parse($from)->startOfDay();
        // Fermo a "oggi a mezzanotte" (non "adesso"), non a metà giornata
        // in corso. Il valore storico resta disponibile solo come fallback:
        // quando esiste il dettaglio giornaliero, il totale principale viene
        // ricalcolato più sopra usando solo le righe consolidate.
        $periodEnd = Carbon::parse($to)->addDay()->startOfDay()->min(Carbon::now()->startOfDay());
        $periodMinutes = max(0, $periodStart->diffInMinutes($periodEnd));

        $awayMinutes = $this->minutesOverlapping($this->awayIntervals($events, $activity, $periodEnd), $periodStart, $periodEnd);

        return round(max(0, ($periodMinutes - $awayMinutes) / 60), 1);
    }

    /**
     * Inizio REALE da cui contare le ore: il primo del periodo richiesto,
     * a meno che gli eventi di questo PC comincino più tardi (item Zabbix
     * attivato a metà periodo) - in quel caso i giorni prima non hanno
     * nessun dato arrivato, e vanno esclusi, non contati come "24h
     * lavorate" di default.
     *
     * @param  list<array<string, mixed>>  $events
     */
    private function effectivePeriodStart(array $events, CarbonInterface $from): Carbon
    {
        $periodStart = Carbon::parse($from)->startOfDay();

        $firstEvent = collect($events)
            ->map(fn (array $event): Carbon => Carbon::parse($event['Time']))
            ->min();

        if ($firstEvent !== null && $firstEvent->greaterThan($periodStart)) {
            return $firstEvent;
        }

        return $periodStart;
    }

    /**
     * @param  list<array<string, mixed>>  $events
     */
    private function hasPowerEvents(array $events): bool
    {
        return collect($events)->contains(fn (array $event): bool => in_array($event['Type'], ['boot', 'resume', 'shutdown', 'unexpected_shutdown', 'sleep'], true));
    }

    /**
     * Unione di tutti gli intervalli in cui il PC non era realmente "sul
     * desktop e in uso": spento/sospeso, bloccato, o senza sessione
     * (logout -> prossimo login). Uniti (non sommati separatamente) per
     * non sottrarre due volte lo stesso minuto quando, ad esempio, uno
     * spegnimento e l'assenza di sessione si sovrappongono.
     *
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, mixed>|null  $activity
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function awayIntervals(array $events, ?array $activity, Carbon $openEnd): array
    {
        $downtime = $this->hasPowerEvents($events)
            ? $this->downtimeIntervals($events, $openEnd)
            : $this->triggerDowntimeIntervals($activity);

        return $this->mergeIntervals([
            ...$downtime,
            ...$this->lockedIntervals($events, $openEnd),
            ...$this->loggedOutIntervals($events, $openEnd),
        ]);
    }

    /**
     * Spegnimento/sospensione dal trigger Zabbix "not available"
     * (findActivityHoursForGroup) - fallback finché il PC non ha ancora
     * generato un evento reale di accensione/spegnimento (vedi
     * awayIntervals()).
     *
     * @param  array<string, mixed>|null  $activity
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function triggerDowntimeIntervals(?array $activity): array
    {
        return collect($activity['intervals'] ?? [])
            ->map(fn (array $interval): array => [
                'start' => Carbon::parse($interval['started_at']),
                'end' => Carbon::parse($interval['started_at'])->addMinutes((int) $interval['minutes']),
            ])
            ->all();
    }

    /**
     * Intervalli REALI senza nessuna sessione utente attiva (logout 4647
     * -> login 4624 successivo dello stesso PC) - un logout riporta alla
     * schermata di accesso, diverso da un blocco schermo (4800/4801), ma
     * significa comunque "nessuno sta usando il PC".
     *
     * Un logout senza login successivo nei dati disponibili non significa
     * che l'utente sia tornato subito dopo - resta senza sessione fino
     * alla fine del periodo interrogato (bug reale, 18/09/2026: "Accesso
     * 09:45, Ultimo 11:09, Ore 5,3h" - un logout aperto veniva scartato
     * del tutto, quindi il resto della giornata contava come attivo pur
     * non essendoci nessuna prova che qualcuno stesse usando il PC).
     *
     * @param  list<array<string, mixed>>  $events
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function loggedOutIntervals(array $events, Carbon $openEnd): array
    {
        $sorted = collect($events)
            ->filter(fn (array $event): bool => in_array($event['Type'], ['login', 'logout'], true))
            ->sortBy('Time')
            ->values();

        $intervals = [];
        $loggedOutSince = null;

        foreach ($sorted as $event) {
            $time = Carbon::parse($event['Time']);

            if ($event['Type'] === 'logout') {
                $loggedOutSince ??= $time;

                continue;
            }

            if ($loggedOutSince !== null && $time->greaterThan($loggedOutSince)) {
                $intervals[] = ['start' => $loggedOutSince, 'end' => $time];
                $loggedOutSince = null;
            }
        }

        if ($loggedOutSince !== null && $openEnd->greaterThan($loggedOutSince)) {
            $intervals[] = ['start' => $loggedOutSince, 'end' => $openEnd];
        }

        return $intervals;
    }

    /**
     * Fonde intervalli sovrapposti o adiacenti in una lista senza
     * sovrapposizioni, cosi' minutesOverlapping() non conta due volte lo
     * stesso minuto quando due fonti (es. spegnimento e logout) coprono
     * lo stesso momento.
     *
     * @param  list<array{start: Carbon, end: Carbon}>  $intervals
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function mergeIntervals(array $intervals): array
    {
        $sorted = collect($intervals)->sortBy(fn (array $interval): int => $interval['start']->timestamp)->values();

        $merged = [];
        foreach ($sorted as $interval) {
            $last = $merged === [] ? null : $merged[count($merged) - 1];

            if ($last !== null && $interval['start']->lessThanOrEqualTo($last['end'])) {
                if ($interval['end']->greaterThan($last['end'])) {
                    $merged[count($merged) - 1]['end'] = $interval['end'];
                }

                continue;
            }

            $merged[] = $interval;
        }

        return $merged;
    }

    /**
     * Intervalli REALI di spegnimento/sospensione (spegnimento o
     * sospensione -> accensione o ripresa successiva dello stesso PC),
     * stessa logica di accoppiamento di lockedIntervals() ma sugli eventi
     * di alimentazione del System log invece che di blocco schermo.
     *
     * Uno spegnimento/sospensione senza una successiva accensione/ripresa
     * nei dati disponibili resta spento fino alla fine del periodo
     * interrogato, stessa correzione del 18/09/2026 di loggedOutIntervals()
     * - altrimenti il resto della giornata contava come attivo.
     *
     * @param  iterable<array<string, mixed>>  $events
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function downtimeIntervals(iterable $events, Carbon $openEnd): array
    {
        $sorted = collect($events)
            ->filter(fn (array $event): bool => in_array($event['Type'], ['boot', 'resume', 'shutdown', 'unexpected_shutdown', 'sleep'], true))
            ->sortBy('Time')
            ->values();

        $intervals = [];
        $downSince = null;

        foreach ($sorted as $event) {
            $time = Carbon::parse($event['Time']);
            $isDown = in_array($event['Type'], ['shutdown', 'unexpected_shutdown', 'sleep'], true);

            if ($isDown) {
                $downSince ??= $time;

                continue;
            }

            if ($downSince !== null && $time->greaterThan($downSince)) {
                $intervals[] = ['start' => $downSince, 'end' => $time];
                $downSince = null;
            }
        }

        if ($downSince !== null && $openEnd->greaterThan($downSince)) {
            $intervals[] = ['start' => $downSince, 'end' => $openEnd];
        }

        return $intervals;
    }

    /**
     * Durata REALE di ogni intervallo bloccato (blocco 4800 -> sblocco
     * 4801 successivo dello stesso PC), non una stima fissa - bug reale
     * corretto il 17/09/2026 (richiesto esplicitamente: "mi conta le ore
     * che il pc è acceso con la schermata di blocco sbloccata"): prima si
     * contavano 15 minuti fissi per ogni evento di blocco, quindi un
     * blocco di 8 ore notturne valeva quanto uno di 10 secondi.
     *
     * Un blocco senza uno sblocco corrispondente nel periodo (es. ancora
     * bloccato all'ultimo evento disponibile) resta bloccato fino alla
     * fine del periodo interrogato - bug reale corretto il 18/09/2026
     * ("Accesso 09:45, Ultimo 11:09, Ore 5,3h"): un blocco aperto veniva
     * scartato del tutto invece di contare come "via" fino a fine
     * periodo, quindi il resto della giornata contava come attivo pur
     * non essendoci nessuna prova di uno sblocco.
     *
     * @param  iterable<array<string, mixed>>  $events
     */
    private function totalLockedMinutes(iterable $events, Carbon $openEnd): int
    {
        return (int) collect($this->lockedIntervals($events, $openEnd))
            ->sum(fn (array $interval): int => $interval['start']->diffInMinutes($interval['end']));
    }

    /**
     * Stessa logica di accoppiamento di totalLockedMinutes(), ma
     * restituisce gli intervalli veri (non solo il totale) - serve al
     * dettaglio giorno per giorno (vedi dailyActiveUnlockedHours()), che
     * deve sapere QUANDO è avvenuto ogni blocco, non solo quanto è durato
     * in tutto il periodo.
     *
     * @param  iterable<array<string, mixed>>  $events
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function lockedIntervals(iterable $events, Carbon $openEnd): array
    {
        $sorted = collect($events)
            ->filter(fn (array $event): bool => in_array($event['Type'], ['lock', 'unlock'], true))
            ->sortBy('Time')
            ->values();

        $intervals = [];
        $lockedAt = null;

        foreach ($sorted as $event) {
            $time = Carbon::parse($event['Time']);

            if ($event['Type'] === 'lock') {
                $lockedAt ??= $time;

                continue;
            }

            if ($lockedAt !== null && $time->greaterThan($lockedAt)) {
                $intervals[] = ['start' => $lockedAt, 'end' => $time];
                $lockedAt = null;
            }
        }

        if ($lockedAt !== null && $openEnd->greaterThan($lockedAt)) {
            $intervals[] = ['start' => $lockedAt, 'end' => $openEnd];
        }

        return $intervals;
    }

    /**
     * Dettaglio "un giorno, quante ore" per il click sulla colonna "Ore
     * attive" (richiesto esplicitamente, 17/09/2026: "mi deve uscire per
     * giorni e quante ore ha fatto quel giorno") - per ogni giorno del
     * periodo: 24h meno il tempo spento/sospeso (dagli eventi reali di
     * accensione/spegnimento quando disponibili, altrimenti dal trigger
     * Zabbix "not available" - vedi awayIntervals()) meno il tempo con
     * schermo bloccato in QUEL giorno specifico, non solo il totale del
     * mese.
     *
     * @param  iterable<array<string, mixed>>  $events
     * @param  array<string, mixed>|null  $activity
     * @return list<array{date: string, hours: float|null, standby_hours: float|null, first_access: string|null, last_access: string|null}>
     */
    private function dailyActiveUnlockedHours(iterable $events, ?array $activity, CarbonInterface $from, CarbonInterface $to): array
    {
        $events = collect($events)->all();

        if (! $this->hasPowerEvents($events) && $activity === null) {
            return [];
        }

        // Stesso limite di apertura di activeUnlockedHours(): un blocco,
        // logout o spegnimento ancora aperto all'ultimo dato arrivato
        // resta "via" fino a qui, non oltre - mai inventare un orario di
        // fine oltre ai dati reali.
        $openEnd = Carbon::parse($to)->addDay()->startOfDay()->min(Carbon::now()->startOfDay());
        $awayIntervals = $this->dailyAwayIntervals($events, $activity, $openEnd);
        // Stesso bug del 18/09/2026 di activeUnlockedHours(): un giorno
        // prima del primo evento arrivato per questo PC (di qualsiasi
        // tipo, non solo accensione/spegnimento) non ha nessun dato, non
        // va contato come "24h lavorate" di default.
        $effectiveStart = $events !== []
            ? $this->effectivePeriodStart($events, $from)
            : Carbon::parse($from)->startOfDay();

        $days = [];
        $cursor = $effectiveStart->copy()->startOfDay();
        // Mai un giorno futuro NÉ quello odierno ancora in corso (bug
        // reale, 17/09/2026: un report del mese in corso mostrava "24,0h"
        // anche per il 23/09 con oggi 17/09; bug simile il 18/09/2026 -
        // "il 18 come è possibile se è oggi" - il giorno corrente veniva
        // comunque mostrato come se fosse già concluso, es. 16,7h alle
        // 10:30). Un giorno non ancora finito non ha un totale reale da
        // mostrare: si vede solo il giorno prima, completo, finché quello
        // di oggi non è passato anche lui.
        $end = Carbon::parse($to)->startOfDay()->min(Carbon::now()->startOfDay()->subDay());

        while ($cursor->lessThanOrEqualTo($end)) {
            $dayStart = $cursor->copy()->max($effectiveStart);
            $dayEnd = $cursor->copy()->addDay();

            $firstAccess = $this->firstAccessTime($events, $dayStart, $dayEnd);
            $lastAccess = $this->lastAccessTime($events, $dayStart, $dayEnd);

            $hours = null;
            $awayMinutes = 0;
            if ($firstAccess !== null && $lastAccess !== null && $lastAccess->greaterThan($firstAccess)) {
                $observedMinutes = max(0, $firstAccess->diffInMinutes($lastAccess));
                $awayMinutes = $this->minutesOverlapping($awayIntervals, $firstAccess, $lastAccess);
                $hours = round(max(0, ($observedMinutes - $awayMinutes) / 60), 1);
            }
            $standbyHours = null;
            if ($firstAccess !== null && $lastAccess !== null && $lastAccess->greaterThan($firstAccess)) {
                $standbyHours = round(max(0, $awayMinutes / 60), 1);
            }

            $days[] = [
                'date' => $cursor->toDateString(),
                'hours' => $hours,
                'standby_hours' => $standbyHours,
                'first_access' => $firstAccess?->format('H:i'),
                'last_access' => $lastAccess?->format('H:i'),
            ];
            $cursor->addDay();
        }

        return $days;
    }

    /**
     * Primo accesso reale della giornata (richiesto esplicitamente,
     * 18/09/2026: "mi devi aggiungere... accesso il 1 della giornata") -
     * il primo evento che segna "l'utente è tornato a usare il PC"
     * (login, sblocco), non un orario stimato. Null se quel giorno non è
     * arrivato nessun evento del genere.
     *
     * @param  list<array<string, mixed>>  $events
     */
    private function firstAccessTime(array $events, Carbon $dayStart, Carbon $dayEnd): ?Carbon
    {
        // Solo login/sblocco: un avvio (boot) o una ripresa da sospensione
        // (resume) non provano che un utente sia davvero tornato al PC in
        // quel momento (può restare acceso alla schermata di accesso per
        // ore) - un vero "accesso" richiede l'azione umana.
        return collect($events)
            ->filter(fn (array $event): bool => in_array($event['Type'], ['login', 'unlock'], true))
            ->map(fn (array $event): Carbon => Carbon::parse($event['Time']))
            ->filter(fn (Carbon $time): bool => $time->greaterThanOrEqualTo($dayStart) && $time->lessThan($dayEnd))
            ->min();
    }

    /**
     * Nel dettaglio giornaliero la finestra è già delimitata da
     * Accesso-Ultimo; sottrarre anche logout -> prossimo login può
     * azzerare proprio quella finestra quando i due eventi coincidono con
     * gli estremi mostrati.
     *
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, mixed>|null  $activity
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function dailyAwayIntervals(array $events, ?array $activity, Carbon $openEnd): array
    {
        $downtime = $this->hasPowerEvents($events)
            ? $this->downtimeIntervals($events, $openEnd)
            : $this->triggerDowntimeIntervals($activity);

        return $this->mergeIntervals([
            ...$downtime,
            ...$this->lockedIntervals($events, $openEnd),
        ]);
    }

    /**
     * Ultimo accesso reale della giornata (richiesto esplicitamente,
     * 18/09/2026: "e l'ultimo della giornata") - l'ultimo evento che
     * segna "l'utente ha smesso di usare il PC" (blocco, logout,
     * spegnimento, sospensione) in quel giorno specifico.
     *
     * @param  list<array<string, mixed>>  $events
     */
    private function lastAccessTime(array $events, Carbon $dayStart, Carbon $dayEnd): ?Carbon
    {
        return collect($events)
            ->filter(fn (array $event): bool => in_array($event['Type'], ['lock', 'logout', 'shutdown', 'unexpected_shutdown', 'sleep'], true))
            ->map(fn (array $event): Carbon => Carbon::parse($event['Time']))
            ->filter(fn (Carbon $time): bool => $time->greaterThanOrEqualTo($dayStart) && $time->lessThan($dayEnd))
            ->max();
    }

    /**
     * Minuti di sovrapposizione tra una lista di intervalli e una
     * finestra [$windowStart, $windowEnd) - stesso principio già usato
     * altrove nel gestionale per "quanto di questo intervallo ricade
     * dentro questo giorno".
     *
     * @param  list<array{start: Carbon, end: Carbon}>  $intervals
     */
    private function minutesOverlapping(array $intervals, Carbon $windowStart, Carbon $windowEnd): int
    {
        $total = 0;

        foreach ($intervals as $interval) {
            $overlapStart = $interval['start']->greaterThan($windowStart) ? $interval['start'] : $windowStart;
            $overlapEnd = $interval['end']->lessThan($windowEnd) ? $interval['end'] : $windowEnd;

            if ($overlapEnd->greaterThan($overlapStart)) {
                $total += $overlapStart->diffInMinutes($overlapEnd);
            }
        }

        return $total;
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "deve pesare questi valori
     * nel punteggio") - CPU/RAM medie (da trend Zabbix) e disco libero
     * (ultimo valore) tolgono un punto ciascuno se in stato critico,
     * stesse identiche soglie già usate nei popup di dettaglio
     * (UpdateZabbixMonitoringReport::higherIsWorseClass()/
     * lowerIsWorseClass()) - non una seconda scala inventata qui.
     *
     * @param  array<string, mixed>  $metrics
     */
    private function score(array $metrics): int
    {
        $score = 5;

        if (($this->networkSummary($metrics)['status'] ?? 'unknown') === 'red') {
            $score -= 1;
        }

        if (($this->updatesSummary($metrics)['status'] ?? 'unknown') === 'red') {
            $score -= 1;
        }

        $cpu = $metrics['cpu_used_percent'] ?? null;
        if (is_numeric($cpu)) {
            $score -= match (true) {
                (float) $cpu >= 90 => 2,
                (float) $cpu >= 80 => 1,
                default => 0,
            };
        }

        $ram = $metrics['ram_used_percent'] ?? null;
        if (is_numeric($ram)) {
            $score -= match (true) {
                (float) $ram >= 90 => 2,
                (float) $ram >= 80 => 1,
                default => 0,
            };
        }

        $diskFree = $metrics['disk_free_percent'] ?? null;
        if (is_numeric($diskFree)) {
            $score -= match (true) {
                (float) $diskFree < 10 => 2,
                (float) $diskFree < 20 => 1,
                default => 0,
            };
        }

        return max(1, min(5, $score));
    }

    private function speedToMbps(?string $speed): ?float
    {
        if ($speed === null || ! preg_match('/([0-9]+(?:[,.][0-9]+)?)\s*([GMK]?bps)/i', $speed, $matches)) {
            return null;
        }

        $value = (float) str_replace(',', '.', $matches[1]);

        return match (strtolower($matches[2])) {
            'gbps' => $value * 1000,
            'mbps' => $value,
            'kbps' => $value / 1000,
            default => null,
        };
    }
}
