<?php

namespace App\Services;

use App\Models\CustomerSite;
use App\Support\NetworkSpeedFormatter;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wrapper per l'integrazione Zabbix (monitoraggio apparati di rete).
 *
 * REGOLA ASSOLUTA: questo servizio è interamente opzionale. Una sede
 * "base" (solo indirizzo, senza alcun parametro di rete configurato)
 * deve poter passare per questo service senza mai generare un'eccezione:
 * ogni metodo comincia con una guard clause che intercetta questo caso e
 * restituisce un array/null neutro con 'is_configured' => false. Stesso
 * principio per un Zabbix configurato ma irraggiungibile o che risponde
 * con errore: mai un'eccezione che risale fino alla pagina, solo un log
 * e un risultato vuoto - un cliente senza Zabbix (o con Zabbix giù) deve
 * comunque vedere il resto del report/della diagnostica.
 *
 * Stessa identica logica JSON-RPC del client Python
 * (audit-centralizzato/src/zabbix_client.py), riscritta in PHP perché qui
 * serve lato gestionale, non nel bot esterno.
 */
class ZabbixApiService
{
    /**
     * Stato operativo del gruppo host Zabbix di questa sede: online/offline,
     * uptime, carico, traffico in/out. Non lancia mai eccezioni.
     */
    public function getHostStatus(?CustomerSite $site): array
    {
        if (! $site?->zabbix_url || ! $site->zabbix_host_group) {
            return $this->notConfigured();
        }

        return Cache::remember(
            'zabbix.host_status.'.$site->id.'.'.$site->updated_at?->timestamp,
            now()->addMinute(),
            fn (): array => $this->fetchHostStatus($site),
        );
    }

    private function fetchHostStatus(CustomerSite $site): array
    {
        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return $this->notConfigured();
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid', 'status'],
                'groupids' => [$groupId],
            ]);
            if ($hosts === [] || $hosts === null) {
                return $this->notConfigured();
            }

            $hostIds = array_column($hosts, 'hostid');
            $anyDown = collect($hosts)->contains(fn (array $host): bool => (string) $host['status'] === '1');

            $metricsPerHost = array_filter(array_map(
                fn (string $hostId): ?array => $this->findMetricsForHostId($site, $hostId),
                $hostIds,
            ));

            $cpuLoads = array_column($metricsPerHost, 'cpu_used_percent');

            return [
                'is_configured' => true,
                'status' => $anyDown ? 'offline' : 'online',
                'uptime_percent' => null,
                'cpu_load' => $cpuLoads === [] ? null : round(array_sum($cpuLoads) / count($cpuLoads), 1),
                'traffic_in_mbps' => null,
                'traffic_out_mbps' => null,
                'last_check' => now()->toDateTimeString(),
            ];
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per la diagnostica di sede.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return $this->notConfigured();
        }
    }

    /**
     * Host Zabbix + metriche (CPU/RAM/disco/rete) per una macchina precisa,
     * cercata per hostname all'interno del gruppo host della sede. Ritorna
     * null (mai un'eccezione) se il Zabbix non è configurato, irraggiungibile,
     * o l'host non esiste in quel gruppo - il chiamante deve limitarsi a
     * ripiegare sui dati locali dell'agente in quel caso.
     *
     * @return array<string, mixed>|null forma compatibile con l'elemento
     *                                   "zabbix_hosts" che il proxy/agente
     *                                   avrebbe prodotto se avesse potuto
     *                                   interrogare Zabbix da solo - vedi
     *                                   WindowsHostReportRenderer.
     */
    public function findHostForMachine(CustomerSite $site, string $hostname): ?array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group || $hostname === '') {
            return null;
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return null;
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid', 'host', 'name', 'status'],
                'groupids' => [$groupId],
                'selectInterfaces' => ['ip', 'dns'],
                'selectGroups' => ['name'],
                'selectInventory' => ['software', 'software_app_a', 'software_app_b', 'software_app_c'],
                'selectMacros' => ['macro', 'value'],
                'search' => ['host' => $hostname],
                'searchWildcardsEnabled' => true,
            ]);

            $host = collect($hosts)->first(
                fn (array $h): bool => strcasecmp((string) $h['host'], $hostname) === 0
                    || strcasecmp((string) $h['name'], $hostname) === 0,
            ) ?? ($hosts[0] ?? null);

            if ($host === null) {
                return null;
            }

            $metrics = $this->findMetricsForHostId(
                $site,
                (string) $host['hostid'],
                $host['inventory'] ?? [],
                $host['macros'] ?? [],
            ) ?? [];

            return [
                'hostid' => $host['hostid'],
                'host' => $host['host'],
                'name' => $host['name'],
                'status' => (string) $host['status'],
                'interfaces' => $host['interfaces'] ?? [],
                'groups' => $host['groups'] ?? [],
                'metrics' => $metrics,
            ];
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per le metriche macchina.', [
                'customer_site_id' => $site->id,
                'hostname' => $hostname,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * TUTTI gli host del gruppo Zabbix della sede, ciascuno con le proprie
     * metriche (CPU/RAM/disco/rete) - non solo quello che corrisponde
     * all'agente locale. Il report mensile ne fa una tabella per host: un
     * cliente con 30 PC monitorati su Zabbix vede 30 valutazioni separate,
     * non solo quella del PC su cui gira l'agente ADMonitorPro (che da solo
     * raccoglie il proprio disco, ma non CPU/RAM/rete di computer che non è
     * lui). Mai un'eccezione: array vuoto se non configurato/irraggiungibile.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllHostsInGroup(CustomerSite $site): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        // Cache di 5 minuti rimossa su richiesta esplicita (18/09/2026):
        // durante il debug di oggi ha causato confusione reale - dopo aver
        // corretto una configurazione Zabbix, rigenerare un report entro 5
        // minuti serviva ancora l'elenco host/metriche di PRIMA della
        // correzione. Era nata per un problema diverso (14/09/2026,
        // relay:pull-reports che chiamava questo metodo decine di volte in
        // pochi minuti per il pull backlog dei report macchina) - se quel
        // rallentamento dovesse ripresentarsi, va risolto lì (es. caricare
        // l'elenco host una sola volta per l'intero batch), non qui a
        // scapito della freschezza dei dati di un report generato a mano.
        return $this->findAllHostsInGroupUncached($site);
    }

    private function findAllHostsInGroupUncached(CustomerSite $site): array
    {
        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid', 'host', 'name', 'status'],
                'groupids' => [$groupId],
                'selectInterfaces' => ['ip', 'dns', 'type'],
                'selectGroups' => ['name'],
                // 'macaddress_a' (richiesto esplicitamente, 16/09/2026): serve
                // per confrontare un PC visto dall'agente Zeniith con lo stesso
                // PC visto da Zabbix per un identificativo più affidabile del
                // nome (che può differire/essere rinominato tra le due
                // fonti) - vedi findMetricsForHostId(). Popolato SOLO se il
                // template Zabbix del cliente lo raccoglie: nessuna garanzia
                // che sia sempre presente, va trattato come opzionale.
                'selectInventory' => ['software', 'software_app_a', 'software_app_b', 'software_app_c', 'macaddress_a'],
                'selectMacros' => ['macro', 'value'],
            ]) ?? [];

            return collect($hosts)->map(fn (array $host): array => [
                'hostid' => $host['hostid'],
                'host' => $host['host'],
                'name' => $host['name'],
                'status' => (string) $host['status'],
                'interfaces' => $host['interfaces'] ?? [],
                'groups' => $host['groups'] ?? [],
                // Interfaccia Zabbix di tipo 1 = Agente (quello che usano i PC
                // Windows), tipo 2 = SNMP (quasi sempre switch/AP/firewall/
                // router). Un host con almeno un'interfaccia agente è un PC;
                // uno con SOLO interfacce SNMP (o simili) non lo è mai, a
                // prescindere da come si chiama - non affidabile dedurlo dal
                // nome ("Switch PoE UBNT" potrebbe chiamarsi "Ufficio-3").
                // Serve a WindowsHostReportRenderer per non mettere apparati
                // di rete nella tabella PC ("N/D" perenne, dato che non hanno
                // mai CPU/RAM/disco stile Windows).
                'is_network_device' => $host['interfaces'] !== []
                    && ! collect($host['interfaces'])->contains(fn (array $interface): bool => (string) ($interface['type'] ?? '') === '1'),
                'metrics' => $this->findMetricsForHostId(
                    $site,
                    (string) $host['hostid'],
                    $host['inventory'] ?? [],
                    $host['macros'] ?? [],
                ) ?? [],
            ])->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per l\'elenco host del gruppo.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Problemi/allarmi attivi di TUTTO il gruppo host della sede, nella
     * stessa forma che WindowsHostReportRenderer si aspetta (name, clock,
     * hosts[].hostid).
     *
     * @return list<array<string, mixed>>
     */
    public function findActiveProblemsForGroup(CustomerSite $site): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        // Cache rimossa su richiesta esplicita (18/09/2026) - vedi
        // findAllHostsInGroup() per il motivo.
        return $this->findActiveProblemsForGroupUncached($site);
    }

    /**
     * Problemi attivi del gruppo host per la sincronizzazione in background
     * degli allarmi. A differenza degli altri metodi distingue un errore
     * (null: Zabbix giù o non configurato, NON va interpretato come "nessun
     * problema") da un gruppo realmente senza problemi ([]).
     *
     * @return list<array{eventid: string, name: string, clock: string, severity: string}>|null
     */
    public function activeProblemsForSync(CustomerSite $site): ?array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return null;
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return null;
            }

            return collect($this->call($site, 'problem.get', [
                'output' => ['eventid', 'name', 'clock', 'severity'],
                'groupids' => [$groupId],
                'acknowledged' => false,
                'sortfield' => ['eventid'],
                'sortorder' => 'DESC',
            ]) ?? [])->values()->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per la sincronizzazione allarmi.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function findActiveProblemsForGroupUncached(CustomerSite $site): array
    {
        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid'],
                'groupids' => [$groupId],
            ]) ?? [];

            return collect($hosts)
                ->pluck('hostid')
                ->filter()
                ->flatMap(fn (string $hostId): array => $this->findActiveProblems($site, $hostId))
                ->values()
                ->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per i problemi attivi del gruppo.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Ore di attività stimate per PC nel periodo, ricostruite dagli eventi
     * del trigger "agente non disponibile" (ogni PC Windows monitorato ne
     * ha uno, è quello che genera problemi tipo "Windows: Zabbix agent is
     * not available" - li abbiamo già visti nella diagnostica reale). Ogni
     * transizione PROBLEM→OK di quel trigger è un ciclo spegnimento/
     * riaccensione (o sospensione): il tempo FUORI da questi intervalli
     * nel periodo è il tempo stimato di attività. Non è un dato perfetto
     * (un PC acceso ma inattivo conta come "attivo" comunque), solo una
     * stima best-effort - non lancia mai eccezioni, un cliente senza
     * questo trigger configurato semplicemente non ha questo dato.
     *
     * @return array<string, array{hours: float, daily_average: float, cycles: int, anomalous: bool}>
     */
    public function findActivityHoursForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        // Cache rimossa su richiesta esplicita (18/09/2026) - vedi
        // findAllHostsInGroup() per il motivo.
        return $this->findActivityHoursForGroupUncached($site, $from, $to);
    }

    private function findActivityHoursForGroupUncached(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $triggers = $this->call($site, 'trigger.get', [
                'output' => ['triggerid'],
                'groupids' => [$groupId],
                'search' => ['description' => 'not available'],
                'selectHosts' => ['hostid'],
            ]) ?? [];
            if ($triggers === []) {
                return [];
            }

            // Un trigger per host: mappa hostid -> triggerid per raggruppare
            // gli eventi (di TUTTI i trigger insieme, una sola chiamata) per
            // host dopo averli ricevuti.
            $hostIdByTriggerId = [];
            foreach ($triggers as $trigger) {
                $hostId = $trigger['hosts'][0]['hostid'] ?? null;
                if ($hostId !== null) {
                    $hostIdByTriggerId[$trigger['triggerid']] = $hostId;
                }
            }

            $events = $this->call($site, 'event.get', [
                'output' => ['clock', 'value', 'objectid'],
                'objectids' => array_keys($hostIdByTriggerId),
                'time_from' => $from->clone()->startOfDay()->timestamp,
                'time_till' => $to->clone()->endOfDay()->timestamp,
                'sortfield' => ['clock'],
                'sortorder' => 'ASC',
            ]) ?? [];

            $eventsByHost = [];
            foreach ($events as $event) {
                $hostId = $hostIdByTriggerId[$event['objectid']] ?? null;
                if ($hostId !== null) {
                    $eventsByHost[$hostId][] = $event;
                }
            }

            $periodEnd = min($to, now());
            $periodSeconds = (int) max(0, $periodEnd->timestamp - $from->timestamp);
            $days = (int) max(1, $from->diffInDays($periodEnd) + 1);

            // Su TUTTI gli host che hanno il trigger, non solo quelli con
            // eventi: un host mai andato giù nel periodo non ha eventi
            // affatto, ma è comunque "100% attivo" - va calcolato lo
            // stesso, non saltato.
            $result = [];
            foreach (array_unique($hostIdByTriggerId) as $hostId) {
                $result[$hostId] = $this->activityFromEvents($eventsByHost[$hostId] ?? [], $from, $periodEnd, $periodSeconds, $days);
            }

            return $result;
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per il calcolo delle ore di attività.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<int, array{clock: string, value: string}>  $events  ordinati per clock crescente
     * @return array{hours: float, daily_average: float, cycles: int, anomalous: bool, intervals: list<array{started_at: string, minutes: int}>}
     */
    private function activityFromEvents(array $events, CarbonInterface $from, CarbonInterface $periodEnd, int $periodSeconds, int $days): array
    {
        $downtimeSeconds = 0;
        $cycles = 0;
        $problemStartedAt = null;
        // Ogni periodo di inattività (data/ora di inizio + durata), non
        // solo il totale - richiesto esplicitamente per il report: "il
        // giorno tot a questa ora tot il PC è stato inattivo per tot
        // minuti", non solo un numero aggregato di ore.
        $intervals = [];

        foreach ($events as $event) {
            $clock = (int) $event['clock'];
            $isProblem = (string) $event['value'] === '1';

            if ($isProblem) {
                $problemStartedAt = $clock;
                $cycles++;
            } elseif ($problemStartedAt !== null) {
                $duration = max(0, $clock - $problemStartedAt);
                $downtimeSeconds += $duration;
                $intervals[] = ['started_at' => $problemStartedAt, 'minutes' => (int) round($duration / 60)];
                $problemStartedAt = null;
            }
        }

        // Il PC è ancora "giù" alla fine del periodo esaminato (l'ultimo
        // evento è un PROBLEM senza un OK a chiuderlo): conta il downtime
        // fino alla fine del periodo, non oltre.
        if ($problemStartedAt !== null) {
            $duration = max(0, $periodEnd->timestamp - $problemStartedAt);
            $downtimeSeconds += $duration;
            $intervals[] = ['started_at' => $problemStartedAt, 'minutes' => (int) round($duration / 60)];
        }

        $activeSeconds = max(0, $periodSeconds - $downtimeSeconds);
        $hours = round($activeSeconds / 3600, 1);
        $dailyAverage = round($hours / $days, 1);

        return [
            'hours' => $hours,
            'daily_average' => $dailyAverage,
            'days' => $days,
            'cycles' => $cycles,
            // Totale minuti di inattività nel periodo, per la colonna
            // "Inattività" della tabella - preciso, a differenza della
            // somma dei soli 20 intervalli più recenti mostrati sotto
            // (intervals), che potrebbe non coprire tutto il periodo su
            // un host con molti cicli.
            'downtime_minutes' => (int) round($downtimeSeconds / 60),
            // Più di 2 spegnimenti/sospensioni al giorno in media: soglia
            // decisa insieme all'utente, facile da cambiare se in pratica
            // segnala troppo/troppo poco.
            'anomalous' => $cycles > (2 * $days),
            // I più recenti prima, e limitati a 20: un host con centinaia
            // di cicli (es. un problema di configurazione che lo fa
            // sembrare giù/su in continuazione) non deve gonfiare il
            // report con centinaia di righe - i più recenti sono quelli
            // utili da controllare.
            'intervals' => collect($intervals)
                ->sortByDesc('started_at')
                ->take(20)
                ->map(fn (array $interval): array => [
                    'started_at' => Carbon::createFromTimestamp($interval['started_at'])->toIso8601String(),
                    'minutes' => $interval['minutes'],
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Media REALE di CPU/RAM del periodo per ogni host del gruppo -
     * richiesto esplicitamente (18/09/2026: "facciamo il fattore media
     * cpu e ram però che la prende Zabbix, non noi") - letta dai "trend"
     * che Zabbix stesso calcola e conserva per gli item numerici (una
     * riga per ora con avg/min/max/num campioni, indipendentemente da
     * quanto spesso l'agente invia il valore) via trend.get, non
     * ricalcolata a mano dai campioni grezzi. Richiede che l'item abbia
     * lo storico "Trend" abilitato (non "Non conservare") - un item senza
     * trend configurato viene semplicemente escluso, non stimato.
     *
     * @return array<string, array{cpu_used_percent: float|null, ram_used_percent: float|null}> hostid Zabbix => medie
     */
    public function findAverageCpuRamForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid'],
                'groupids' => [$groupId],
            ]) ?? [];
            if ($hosts === []) {
                return [];
            }
            $hostIds = array_column($hosts, 'hostid');

            // Solo item numerici (0 = float, 3 = intero senza segno) - i
            // trend non esistono per gli item di tipo Log/Testo/Carattere
            // usati dagli eventlog[] altrove in questo file.
            $items = $this->call($site, 'item.get', [
                'output' => ['itemid', 'hostid', 'key_'],
                'hostids' => $hostIds,
                'search' => ['key_' => ['system.cpu.util', 'vm.memory.util', 'vm.memory.size[']],
                'searchByAny' => true,
                'searchWildcardsEnabled' => true,
                'filter' => ['status' => 0, 'value_type' => [0, 3]],
            ]) ?? [];
            if ($items === []) {
                return [];
            }

            // Un solo item per host/metrica: quando il template espone sia
            // la chiave "diretta" (già in percentuale) sia quella
            // "calcolata a mano" (es. system.cpu.util[,idle], da
            // invertire), preferiamo sempre la diretta - stessa priorità
            // già usata in findMetricsForHostId() per l'ultimo valore.
            $cpuItemByHost = [];
            $cpuInvertByHost = [];
            $ramItemByHost = [];
            foreach ($items as $item) {
                $hostId = (string) $item['hostid'];
                $key = strtolower((string) $item['key_']);

                if ($key === 'system.cpu.util') {
                    $cpuItemByHost[$hostId] = (string) $item['itemid'];
                    $cpuInvertByHost[$hostId] = false;
                } elseif (str_starts_with($key, 'system.cpu.util[') && ! isset($cpuItemByHost[$hostId])) {
                    $cpuItemByHost[$hostId] = (string) $item['itemid'];
                    $cpuInvertByHost[$hostId] = str_contains($key, 'idle');
                } elseif ($key === 'vm.memory.util') {
                    $ramItemByHost[$hostId] = (string) $item['itemid'];
                } elseif (str_starts_with($key, 'vm.memory.size[pused') && ! isset($ramItemByHost[$hostId])) {
                    $ramItemByHost[$hostId] = (string) $item['itemid'];
                }
            }

            $hostIdByItemId = [];
            foreach ($cpuItemByHost as $hostId => $itemId) {
                $hostIdByItemId[$itemId] = ['host_id' => $hostId, 'metric' => 'cpu'];
            }
            foreach ($ramItemByHost as $hostId => $itemId) {
                $hostIdByItemId[$itemId] = ['host_id' => $hostId, 'metric' => 'ram'];
            }
            if ($hostIdByItemId === []) {
                return [];
            }

            $trends = $this->call($site, 'trend.get', [
                'output' => ['itemid', 'value_avg', 'num'],
                'itemids' => array_keys($hostIdByItemId),
                'time_from' => $from->clone()->startOfDay()->timestamp,
                'time_till' => $to->clone()->endOfDay()->timestamp,
            ]) ?? [];

            // Media pesata per numero di campioni di ogni riga oraria (un
            // trend con 60 campioni in quell'ora conta più di uno con 2) -
            // non una semplice media delle medie orarie.
            $weightedSum = [];
            $weightTotal = [];
            foreach ($trends as $trend) {
                $itemId = (string) ($trend['itemid'] ?? '');
                $num = (int) ($trend['num'] ?? 0);
                $avg = (float) ($trend['value_avg'] ?? 0);
                if ($num <= 0 || ! isset($hostIdByItemId[$itemId])) {
                    continue;
                }

                $weightedSum[$itemId] = ($weightedSum[$itemId] ?? 0) + ($avg * $num);
                $weightTotal[$itemId] = ($weightTotal[$itemId] ?? 0) + $num;
            }

            $result = [];
            foreach ($hostIdByItemId as $itemId => $context) {
                if (! isset($weightTotal[$itemId])) {
                    continue;
                }

                $average = $weightedSum[$itemId] / $weightTotal[$itemId];
                if ($context['metric'] === 'cpu' && ($cpuInvertByHost[$context['host_id']] ?? false)) {
                    $average = 100 - $average;
                }

                $hostId = $context['host_id'];
                $result[$hostId] ??= ['cpu_used_percent' => null, 'ram_used_percent' => null];
                $result[$hostId][$context['metric'] === 'cpu' ? 'cpu_used_percent' : 'ram_used_percent'] = round($average, 1);
            }

            return $result;
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per la media CPU/RAM del gruppo.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Periodi di inattività REALE (mouse/tastiera fermi) per ogni host del
     * gruppo, dal trigger Zabbix "Inattività prolungata" (item
     * zeniith.idle.seconds, script get-idle-seconds.ps1 via UserParameter -
     * va configurato sul template/host Zabbix, non da qui: un trigger con
     * espressione tipo `last(/Host/zeniith.idle.seconds)>=300` e quella
     * descrizione esatta). Stessa tecnica già rodata di
     * findActivityHoursForGroup() per "not available" - un trigger Zabbix
     * che sale/scende è già la cronologia degli intervalli, non serve
     * ricostruirla noi da campioni grezzi.
     *
     * Prima di questo metodo il dato veniva raccolto (se il polling era
     * configurato) ma non letto da nessuna parte - un sensore orfano,
     * segnalato esplicitamente ("così non è fatto bene"). Un cliente senza
     * questo trigger configurato ottiene semplicemente un array vuoto: chi
     * chiama resta libero di ripiegare sulla stima dai buchi tra sessioni
     * (WindowsHostReportRenderer::presenceSummaryForUser()).
     *
     * @return array<string, list<array{started_at: string, minutes: int}>> nome host Zabbix (di solito uguale a Computer nelle sessioni Windows) => intervalli, ordinati dal più recente
     */
    public function findIdleIntervalsForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $triggers = $this->call($site, 'trigger.get', [
                'output' => ['triggerid'],
                'groupids' => [$groupId],
                'search' => ['description' => 'Inattività prolungata'],
                'selectHosts' => ['hostid', 'host'],
            ]) ?? [];
            if ($triggers === []) {
                return [];
            }

            // Nome host, non hostid: è così che le sessioni Windows
            // identificano il PC (campo 'Computer'), niente da risolvere
            // ulteriormente con una seconda chiamata a chi consuma questo
            // risultato.
            $hostNameByTriggerId = [];
            foreach ($triggers as $trigger) {
                $hostName = $trigger['hosts'][0]['host'] ?? null;
                if ($hostName !== null) {
                    $hostNameByTriggerId[$trigger['triggerid']] = $hostName;
                }
            }

            $events = $this->call($site, 'event.get', [
                'output' => ['clock', 'value', 'objectid'],
                'objectids' => array_keys($hostNameByTriggerId),
                'time_from' => $from->clone()->startOfDay()->timestamp,
                'time_till' => $to->clone()->endOfDay()->timestamp,
                'sortfield' => ['clock'],
                'sortorder' => 'ASC',
            ]) ?? [];

            $eventsByHost = [];
            foreach ($events as $event) {
                $hostName = $hostNameByTriggerId[$event['objectid']] ?? null;
                if ($hostName !== null) {
                    $eventsByHost[$hostName][] = $event;
                }
            }

            $periodEnd = min($to, now());
            // Su TUTTI gli host che hanno il trigger, non solo quelli con
            // eventi: un host mai stato inattivo abbastanza a lungo nel
            // periodo non ha eventi affatto, ma il dato reale "zero
            // inattività" è comunque disponibile - va distinto da "il
            // trigger non è nemmeno configurato per questo PC" (assente
            // dal risultato), altrimenti chi consuma questo array non può
            // sapere se ripiegare sulla stima o no.
            $result = [];
            foreach (array_unique($hostNameByTriggerId) as $hostName) {
                $result[$hostName] = $this->idleIntervalsFromEvents($eventsByHost[$hostName] ?? [], $periodEnd);
            }

            return $result;
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per gli intervalli di inattività reale.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @param  array<int, array{clock: string, value: string}>  $events  ordinati per clock crescente
     * @return list<array{started_at: string, minutes: int}>
     */
    private function idleIntervalsFromEvents(array $events, CarbonInterface $periodEnd): array
    {
        $intervals = [];
        $problemStartedAt = null;

        foreach ($events as $event) {
            $clock = (int) $event['clock'];
            $isProblem = (string) $event['value'] === '1';

            if ($isProblem) {
                $problemStartedAt = $clock;
            } elseif ($problemStartedAt !== null) {
                $intervals[] = ['started_at' => $problemStartedAt, 'minutes' => (int) round(max(0, $clock - $problemStartedAt) / 60)];
                $problemStartedAt = null;
            }
        }

        // Ancora inattivo alla fine del periodo esaminato (un PROBLEM senza
        // un OK a chiuderlo): conta fino alla fine del periodo, non oltre.
        if ($problemStartedAt !== null) {
            $intervals[] = ['started_at' => $problemStartedAt, 'minutes' => (int) round(max(0, $periodEnd->timestamp - $problemStartedAt) / 60)];
        }

        return collect($intervals)
            ->sortByDesc('started_at')
            ->map(fn (array $interval): array => [
                'started_at' => Carbon::createFromTimestamp($interval['started_at'])->toIso8601String(),
                'minutes' => $interval['minutes'],
            ])
            ->values()
            ->all();
    }

    /**
     * Problemi/allarmi attivi per un host Zabbix, nella stessa forma che
     * WindowsHostReportRenderer si aspetta (name, clock, hosts[].hostid).
     *
     * @return list<array<string, mixed>>
     */
    public function findActiveProblems(CustomerSite $site, string $hostId): array
    {
        if (! $site->zabbix_url) {
            return [];
        }

        try {
            $problems = $this->call($site, 'problem.get', [
                'output' => ['name', 'clock'],
                'hostids' => [$hostId],
                'acknowledged' => false,
                'sortfield' => ['eventid'],
                'sortorder' => 'DESC',
            ]) ?? [];

            return collect($problems)
                ->map(function (array $problem) use ($hostId): array {
                    $problem['hosts'] = $problem['hosts'] ?? [['hostid' => $hostId]];

                    return $problem;
                })
                ->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per i problemi attivi.', [
                'customer_site_id' => $site->id,
                'host_id' => $hostId,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Eventi Windows System letti da Zabbix per i PC del gruppo, nello
     * stesso formato prodotto dal bot in data.user_activity.events. Funziona
     * solo dove sul template/host esiste un item eventlog[System...]; se
     * non c'e', non blocca il report e restituisce semplicemente [].
     *
     * @return list<array{Computer: string, Type: string, Time: string, EventId: int, Source: string|null}>
     */
    public function findWindowsSystemEventsForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid', 'host', 'name'],
                'groupids' => [$groupId],
            ]) ?? [];
            if ($hosts === []) {
                return [];
            }

            $hostNameById = collect($hosts)
                ->mapWithKeys(fn (array $host): array => [
                    (string) $host['hostid'] => (string) ($host['name'] ?: $host['host']),
                ])
                ->all();

            $items = $this->call($site, 'item.get', [
                'output' => ['itemid', 'hostid', 'key_'],
                'hostids' => array_keys($hostNameById),
                'search' => ['key_' => 'eventlog[System'],
                'searchWildcardsEnabled' => true,
                'filter' => ['status' => 0, 'value_type' => 2],
            ]) ?? [];
            if ($items === []) {
                return [];
            }

            $hostIdByItemId = collect($items)
                ->mapWithKeys(fn (array $item): array => [(string) $item['itemid'] => (string) $item['hostid']])
                ->all();

            $itemIdsByHost = collect($items)
                ->groupBy(fn (array $item): string => (string) $item['hostid'])
                ->map(fn ($hostItems) => $hostItems->pluck('itemid')->all())
                ->all();

            $history = $this->historyGetChunkedPerHost($site, $itemIdsByHost, $from, $to, 5000);

            return collect($history)
                ->map(function (array $entry) use ($hostIdByItemId, $hostNameById): ?array {
                    $eventId = (int) ($entry['logeventid'] ?? 0);
                    $source = (string) ($entry['source'] ?? '');
                    $type = $this->windowsSystemEventType($eventId, $source);
                    if ($type === null) {
                        return null;
                    }

                    $hostId = $hostIdByItemId[(string) ($entry['itemid'] ?? '')] ?? null;
                    $computer = $hostId !== null ? ($hostNameById[$hostId] ?? null) : null;
                    if ($computer === null || $computer === '') {
                        return null;
                    }

                    return [
                        'Computer' => $computer,
                        'Type' => $type,
                        // Salvato con l'offset dell'ora italiana, non UTC
                        // (bug reale, 22/09/2026: il report mostrava un
                        // evento delle 15:10 reali come "13:10" - l'app usa
                        // UTC di default e nessun punto del codice
                        // convertiva prima di formattare per lo schermo).
                        // L'istante resta lo stesso, cambia solo l'offset
                        // salvato nella stringa ISO: nessun impatto sui
                        // confronti temporali a valle (Carbon confronta
                        // sempre l'istante reale, non la stringa).
                        'Time' => Carbon::createFromTimestamp((int) $entry['clock'])->setTimezone('Europe/Rome')->toIso8601String(),
                        'EventId' => $eventId,
                        'Source' => $source !== '' ? $source : null,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per gli eventi Windows System.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Eventi sessione Windows letti solo dagli item nativi Zabbix eventlog[].
     *
     * @return list<array{Computer: string, Type: string, Time: string, EventId: int, Source: string|null, Channel: string|null, User: string|null}>
     */
    public function findWindowsSessionEventsForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return [];
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            if ($groupId === null) {
                return [];
            }

            $hosts = $this->call($site, 'host.get', [
                'output' => ['hostid', 'host', 'name'],
                'groupids' => [$groupId],
            ]) ?? [];
            if ($hosts === []) {
                return [];
            }

            $hostNameById = collect($hosts)
                ->mapWithKeys(fn (array $host): array => [
                    (string) $host['hostid'] => (string) ($host['name'] ?: $host['host']),
                ])
                ->all();

            $itemsByKey = $this->call($site, 'item.get', [
                'output' => ['itemid', 'hostid', 'key_'],
                'hostids' => array_keys($hostNameById),
                'search' => ['key_' => 'eventlog['],
                'searchWildcardsEnabled' => true,
                'filter' => ['status' => 0, 'value_type' => 2],
            ]) ?? [];

            // Zabbix non sempre restituisce in modo affidabile gli item
            // eventlog[] cercando solo per key_ con caratteri speciali.
            // Gli item custom del report hanno nomi stabili e verificati:
            // leggiamoli anche per nome, così il collegamento al report non
            // dipende dal match testuale della key.
            $securityItemsByName = $this->call($site, 'item.get', [
                'output' => ['itemid', 'hostid', 'name', 'key_'],
                'hostids' => array_keys($hostNameById),
                'search' => ['name' => 'Windows Security session events'],
                'searchWildcardsEnabled' => true,
                'filter' => ['status' => 0, 'value_type' => 2],
            ]) ?? [];
            $markerItemsByName = $this->call($site, 'item.get', [
                'output' => ['itemid', 'hostid', 'name', 'key_'],
                'hostids' => array_keys($hostNameById),
                'search' => ['name' => 'Zeniith GPO forced logout marker'],
                'searchWildcardsEnabled' => true,
                'filter' => ['status' => 0, 'value_type' => 2],
            ]) ?? [];

            $items = collect($itemsByKey)
                ->concat($securityItemsByName)
                ->concat($markerItemsByName)
                ->unique(fn (array $item): string => (string) ($item['itemid'] ?? ''))
                ->filter(fn (array $item): bool => in_array($this->eventlogChannel((string) ($item['key_'] ?? '')), ['security', 'application'], true))
                ->values()
                ->all();
            if ($items === []) {
                return [];
            }

            $itemContextById = collect($items)
                ->mapWithKeys(fn (array $item): array => [(string) $item['itemid'] => [
                    'host_id' => (string) $item['hostid'],
                    'channel' => $this->eventlogChannel((string) ($item['key_'] ?? '')),
                ]])
                ->all();

            $itemIdsByHost = collect($items)
                ->groupBy(fn (array $item): string => (string) $item['hostid'])
                ->map(fn ($hostItems) => $hostItems->pluck('itemid')->all())
                ->all();

            $history = $this->historyGetChunkedPerHost($site, $itemIdsByHost, $from, $to, 20000);

            return collect($history)
                ->map(function (array $entry) use ($itemContextById, $hostNameById): ?array {
                    $eventId = (int) ($entry['logeventid'] ?? 0);
                    $source = (string) ($entry['source'] ?? '');
                    $channel = $itemContextById[(string) ($entry['itemid'] ?? '')]['channel'] ?? null;
                    $message = (string) ($entry['value'] ?? '');
                    $type = $this->windowsSessionEventType($eventId, $source, $channel, $message);
                    if ($type === null) {
                        return null;
                    }

                    $hostId = $itemContextById[(string) ($entry['itemid'] ?? '')]['host_id'] ?? null;
                    $computer = $hostId !== null ? ($hostNameById[$hostId] ?? null) : null;
                    if ($computer === null || $computer === '') {
                        return null;
                    }

                    return [
                        'Computer' => $computer,
                        'Type' => $type,
                        // Vedi commento in findWindowsSystemEventsForGroup()
                        // sopra: stesso fix, stesso motivo.
                        'Time' => Carbon::createFromTimestamp((int) $entry['clock'])->setTimezone('Europe/Rome')->toIso8601String(),
                        'EventId' => $eventId,
                        'Source' => $source !== '' ? $source : null,
                        'Channel' => $channel,
                        'User' => $this->windowsEventUser($message),
                        'LogonId' => $this->windowsEventLogonId($message),
                    ];
                })
                ->filter()
                ->values()
                ->all();
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per gli eventi sessione Windows.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    private function windowsSystemEventType(int $eventId, string $source): ?string
    {
        return match ($eventId) {
            1 => str_contains(strtolower($source), 'power-troubleshooter') ? 'resume' : null,
            42 => 'sleep',
            1074 => 'shutdown',
            1001 => str_contains(strtolower($source), 'bugcheck') ? 'bsod_crash' : null,
            6005 => 'boot',
            6006 => 'shutdown',
            6008 => 'unexpected_shutdown',
            41 => 'unexpected_shutdown',
            default => null,
        };
    }

    private function windowsSessionEventType(int $eventId, string $source, ?string $channel, string $message = ''): ?string
    {
        $source = strtolower($source);

        if ($channel === 'application' && $eventId === 999 && $source === 'zeniithgpo') {
            return 'forced_logoff_marker';
        }

        return match ($eventId) {
            4624 => $this->isInteractiveWindowsLogon($message) ? 'login' : null,
            4634 => 'session_end',
            4647 => 'logout',
            4800 => 'lock',
            4801 => 'unlock',
            default => null,
        };
    }

    private function isInteractiveWindowsLogon(string $message): bool
    {
        $logonType = $this->windowsEventLogonType($message);

        return $logonType === 2 && $this->windowsEventUser($message) !== null;
    }

    private function windowsEventLogonType(string $message): ?int
    {
        if ($message === '') {
            return null;
        }

        foreach (['Logon Type:', 'Tipo di accesso:', 'Tipo accesso:'] as $label) {
            if (preg_match('/'.preg_quote($label, '/').'\s*(\d+)/i', $message, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return null;
    }

    private function windowsEventLogonId(string $message): ?string
    {
        if ($message === '') {
            return null;
        }

        $logonIds = [];
        foreach (['TargetLogonId:', 'Logon ID:', 'ID accesso:', 'ID di accesso:'] as $label) {
            if (preg_match_all('/'.preg_quote($label, '/').'\s*([^\r\n]+)/i', $message, $matches) < 1) {
                continue;
            }

            foreach ($matches[1] as $match) {
                $logonId = strtolower(trim((string) $match));

                // "GUID accesso:" contiene "ID accesso:" come sottostringa
                // (bug reale, 22/09/2026: un evento 4624 con "Nuovo accesso"
                // ha sempre anche una riga "GUID accesso:", che il regex
                // sopra intercetta per errore) - un GUID (formato
                // {xxxxxxxx-xxxx-...}) non è mai un vero LogonId (sempre
                // esadecimale tipo "0x11fcb38a"), va scartato per non far
                // scegliere il valore sbagliato a end($logonIds) e rompere
                // l'abbinamento login/logout basato su LogonId.
                if ($logonId !== '' && $logonId !== '-' && ! preg_match('/^\{[0-9a-f-]+\}$/i', $logonId)) {
                    $logonIds[] = $logonId;
                }
            }
        }

        return $logonIds === [] ? null : end($logonIds);
    }

    private function eventlogChannel(string $key): ?string
    {
        if (! str_starts_with(strtolower($key), 'eventlog[')) {
            return null;
        }

        $channel = strtolower(trim(strtok(substr($key, strlen('eventlog[')), ',]') ?: ''));

        return $channel !== '' ? $channel : null;
    }

    private function windowsEventUser(string $message): ?string
    {
        if ($message === '') {
            return null;
        }

        $users = [];
        foreach (['Account Name:', 'User Name:', 'Nome account:', 'Nome utente:', 'TargetUserName:'] as $label) {
            if (preg_match_all('/'.preg_quote($label, '/').'\s*([^\r\n]+)/i', $message, $matches) < 1) {
                continue;
            }

            foreach ($matches[1] as $match) {
                // "Nome utente:" nei metadati generici di un evento (es. i
                // marker 999 creati con eventcreate.exe) arriva gia' come
                // "DOMINIO\utente", a differenza dei campi strutturati di
                // 4624/4634 che separano account e dominio. Va normalizzato
                // qui, altrimenti non combacia piu' con lo User (senza
                // dominio) degli eventi di login/lock/unlock nello stesso
                // pairing, e un logout forzato reale finisce scartato
                // (bug reale trovato il 23/09/2026 su luca.neri: il
                // marker forzato delle 17:25 non veniva mai contato).
                $users[] = $this->stripWindowsUserDomainPrefix(trim((string) $match));
            }
        }

        foreach (array_reverse($users) as $user) {
            if ($this->isHumanWindowsAccount($user)) {
                return $user;
            }
        }

        if (preg_match('/utente\s+([^,\s]+)/i', $message, $matches) === 1) {
            $user = $this->stripWindowsUserDomainPrefix(trim($matches[1]));

            return $this->isHumanWindowsAccount($user) ? $user : null;
        }

        return null;
    }

    private function stripWindowsUserDomainPrefix(string $user): string
    {
        $position = strrpos($user, '\\');

        return $position === false ? $user : substr($user, $position + 1);
    }

    private function isHumanWindowsAccount(string $user): bool
    {
        $user = trim($user);
        $normalized = strtoupper($user);

        return $user !== ''
            && $user !== '-'
            && ! str_ends_with($user, '$')
            && ! in_array($normalized, ['SYSTEM', 'LOCAL SERVICE', 'NETWORK SERVICE', 'ANONYMOUS LOGON'], true)
            && ! str_starts_with($normalized, 'DWM-')
            && ! str_starts_with($normalized, 'UMFD-');
    }

    private function findMetricsForHostId(CustomerSite $site, string $hostId, array $inventory = [], array $macros = []): ?array
    {
        $items = $this->call($site, 'item.get', [
            'output' => ['name', 'key_', 'lastvalue'],
            'hostids' => [$hostId],
            'monitored' => true,
        ]);
        if ($items === [] || $items === null) {
            return null;
        }

        $values = [];
        $namesByKey = [];
        foreach ($items as $item) {
            if (filled($item['key_'] ?? null)) {
                $values[$item['key_']] = $item['lastvalue'] ?? null;
                $namesByKey[$item['key_']] = (string) ($item['name'] ?? '');
            }
        }

        $find = function (string ...$needles) use ($values): ?string {
            foreach ($values as $key => $value) {
                $normalized = strtolower(str_replace('"', '', $key));
                $matchesAll = true;
                foreach ($needles as $needle) {
                    if (! str_contains($normalized, strtolower($needle))) {
                        $matchesAll = false;
                        break;
                    }
                }
                if ($matchesAll) {
                    return $value;
                }
            }

            return null;
        };
        $findByName = function (string ...$needles) use ($items): ?string {
            foreach ($items as $item) {
                $normalized = $this->normalizedSearchText((string) ($item['name'] ?? ''));
                $matchesAll = true;
                foreach ($needles as $needle) {
                    if (! str_contains($normalized, $this->normalizedSearchText($needle))) {
                        $matchesAll = false;
                        break;
                    }
                }
                if ($matchesAll) {
                    return $item['lastvalue'] ?? null;
                }
            }

            return null;
        };
        $findExact = function (string $wanted) use ($values): ?string {
            foreach ($values as $key => $value) {
                if (strtolower(str_replace('"', '', $key)) === strtolower($wanted)) {
                    return $value;
                }
            }

            return null;
        };
        $number = fn (?string $value): ?float => is_numeric($value) ? (float) $value : null;

        $firmwareCurrent = $this->firmwareValue($items, false)
            ?? $this->inventoryFirmwareValue($inventory);
        $firmwareLatest = $this->firmwareMacroValue($macros) ?? $this->firmwareValue($items, true);
        $firmwareUpdateStatus = match (true) {
            filled($firmwareCurrent) && filled($firmwareLatest) && version_compare($this->normalizedVersion($firmwareCurrent), $this->normalizedVersion($firmwareLatest), '<') => 'update_available',
            filled($firmwareCurrent) && filled($firmwareLatest) => 'up_to_date',
            default => 'unknown',
        };

        // Le stesse metriche sono esposte con chiavi diverse a seconda del
        // template Zabbix in uso dal cliente: i template "classic" (Zabbix
        // agent) usano vm.memory.size[available]/vfs.fs.size[c:,pfree]/
        // system.cpu.util[,idle], mentre i template più recenti "Windows by
        // Zabbix agent 2 active" espongono già la percentuale pronta
        // (vm.memory.util, system.cpu.util senza parametri) e usano
        // vfs.fs.dependent.size[C:,...] con "pused" (usato) invece di
        // "pfree" (libero). Proviamo prima la versione diretta/più recente,
        // poi ripieghiamo su quella calcolata a mano per non perdere i
        // clienti sul template più vecchio.
        $totalRam = $number($find('vm.memory.size[total'));
        $availableRam = $number($find('vm.memory.size[available'));
        $usedRamRaw = $number($find('vm.memory.size[used'));
        $usedRamPercent = $number($findExact('vm.memory.util')) ?? $number($find('vm.memory.size[pused'));
        if ($usedRamPercent === null && $totalRam && $usedRamRaw !== null) {
            $usedRamPercent = ($usedRamRaw / $totalRam) * 100;
        } elseif ($usedRamPercent === null && $totalRam && $availableRam !== null) {
            $usedRamPercent = (($totalRam - $availableRam) / $totalRam) * 100;
        }
        if ($availableRam === null && $totalRam !== null && $usedRamRaw !== null) {
            $availableRam = $totalRam - $usedRamRaw;
        }

        $diskTotal = $number($find('vfs.fs.', 'c:', 'total'));
        $diskFree = $number($find('vfs.fs.', 'c:', 'free'));
        $diskUsedPercent = $number($find('vfs.fs.', 'c:', 'pused'));
        $diskFreePercent = $number($find('vfs.fs.', 'c:', 'pfree'));
        if ($diskFreePercent === null && $diskUsedPercent !== null) {
            $diskFreePercent = 100 - $diskUsedPercent;
        }
        if ($diskFreePercent === null && $diskTotal && $diskFree !== null) {
            $diskFreePercent = ($diskFree / $diskTotal) * 100;
        }
        if ($diskFreePercent !== null && (float) $diskFreePercent <= 0.0 && $diskTotal && $diskFree !== null && (float) $diskFree > 0.0) {
            $diskFreePercent = ($diskFree / $diskTotal) * 100;
        }

        $cpuUsed = $number($findExact('system.cpu.util'));
        if ($cpuUsed === null) {
            $idleCpu = $number($find('system.cpu.util[', 'idle'));
            $cpuUsed = $idleCpu !== null ? 100 - $idleCpu : $number($find('system.cpu.util['));
        }

        // Velocita di rete: SOLO dallo script PowerShell dedicato
        // "Velocità link Ethernet", mai da net.if.speed[...] (bug reale,
        // 18/09/2026: "velocità di rete... ti ho detto che deve andare
        // una cosa specifica" - un PC con lo script vuoto mostrava
        // comunque un numero, preso da net.if.speed[...], un item nativo
        // di Zabbix meno affidabile perché riflette la velocità NOMINALE
        // dichiarata dal driver/scheda invece di quella realmente
        // negoziata in quel momento - lo stesso limite che aveva reso
        // necessario creare lo script dedicato il 16/09/2026. Se lo
        // script non ha risposto, meglio dire onestamente "dato non
        // disponibile" che mostrare un numero preso da una fonte meno
        // affidabile.
        $networkSpeed = null;

        // Item "Velocità link Ethernet" (system.run[], richiesto
        // esplicitamente, 16/09/2026): script PowerShell lato agente che
        // già seleziona lui stesso la scheda fisica attiva (Up, non
        // Tailscale/Virtual/VPN/Hyper-V) e legge Get-NetAdapter.LinkSpeed -
        // la velocità di link NEGOZIATA (es. 100 Mbps se un cavo/switch
        // limita una scheda da 1 Gbps), non la capacità massima dichiarata
        // della scheda.
        // La chiave dell'item rileva il WiFi lato script PowerShell
        // (PhysicalMediaType) e scrive la stringa letterale "WiFi" al
        // posto del numero quando la scheda attiva è wireless (richiesto
        // esplicitamente, 18/09/2026: "se legge wifi... scriviamo solo
        // WiFi") - va riconosciuta PRIMA di provare a fare il parsing
        // numerico, altrimenti "WiFi" verrebbe scartato come valore non
        // numerico e il dato andrebbe perso invece di segnalare il WiFi.
        // "(WiFi)" resta riconosciuto per compatibilità con la versione
        // precedente dello script (17/09/2026), che accodava l'etichetta
        // a un numero invece di sostituirlo.
        // SOLO per nome esatto dell'item, mai un fallback "per chiave che
        // contiene get-netadapter" (bug reale, 18/09/2026: "il PC ha
        // 2,5 Gbps ma su Zabbix per quel dato non c'è niente") - se
        // sull'host esistono più script PowerShell basati su
        // Get-NetAdapter (es. anche "Velocità massima scheda Ethernet"),
        // un fallback per sola chiave può agganciare l'item SBAGLIATO e
        // mostrare un numero reale ma preso dalla metrica sbagliata,
        // invece di dire onestamente "dato non disponibile".
        $powershellLinkSpeedRaw = $findByName('velocita link ethernet');
        $isLiteralWifi = $powershellLinkSpeedRaw !== null && strtolower(trim($powershellLinkSpeedRaw)) === 'wifi';
        $isWifi = $isLiteralWifi
            || ($powershellLinkSpeedRaw !== null && str_contains(strtolower($powershellLinkSpeedRaw), '(wifi)'));
        // "WiFi" puro (nessun numero, formato attuale dello script) non va
        // mai passato al parser numerico - "(WiFi)" in coda a un numero
        // (formato precedente, ancora supportato) invece sì, il numero
        // resta valido e va tenuto.
        $powershellLinkSpeed = $isLiteralWifi ? null : $this->parseLinkSpeedString($powershellLinkSpeedRaw);
        if ($powershellLinkSpeed !== null) {
            $networkSpeed = $powershellLinkSpeed;
        }
        // net.if.speed[...] (nativo Zabbix) NON va bene per la velocità
        // NEGOZIATA (vedi sopra), ma per la capacità MASSIMA della scheda
        // è proprio quello che riporta di norma (la velocità nominale
        // dichiarata dal driver) - richiesto esplicitamente, 18/09/2026:
        // "se [il nostro item] non arriva... usiamo quello" - qui resta
        // un fallback valido, solo quando lo script dedicato non ha
        // risposto, mai per la velocità di link.
        $excludePattern = '/virtual|vpn|bluetooth|hyper-v|vmware|tap|loopback|wi-?fi|wireless|wlan|802\.11/i';
        $nativeAdapterSpeeds = [];
        foreach ($values as $key => $value) {
            if (! str_starts_with(strtolower($key), 'net.if.speed[') || ! is_numeric($value)) {
                continue;
            }
            if (preg_match($excludePattern, $namesByKey[$key] ?? '')) {
                continue;
            }
            $nativeAdapterSpeeds[] = (float) $value;
        }
        $nativeAdapterMaxSpeed = $nativeAdapterSpeeds === [] ? null : max($nativeAdapterSpeeds);

        $networkAdapterMaxSpeed = $this->parseLinkSpeedString(
            $findByName('velocita massima scheda ethernet')
                ?? $find('network.adapter.max.speed')
                ?? $find('vfs.file.contents', 'network-adapter-max-speed.txt')
                ?? $find('velocita massima scheda')
                ?? $find('velocità massima scheda')
                ?? $find('nic max speed'),
        ) ?? $nativeAdapterMaxSpeed;

        // Item "Aggiornamenti Windows in sospeso" (system.run[], richiesto
        // esplicitamente, 17/09/2026): script PowerShell lato agente che
        // interroga l'API nativa di Windows Update (Microsoft.Update.
        // Session, nessun software da installare) e restituisce un JSON
        // con titolo/gravità/KB di ogni aggiornamento non installato. `[]`
        // (array vuoto, non stringa vuota) è un valore vero - PC senza
        // aggiornamenti in sospeso -, non lo stesso di "dato non arrivato".
        $windowsUpdatesPending = $this->parseWindowsUpdatesPending(
            $findByName('aggiornamenti windows in sospeso')
                ?? $find('system.run[', 'microsoft.update.session')
                ?? $find('windows.updates.pending'),
        );

        $hostname = $find('system.hostname');
        $os = $findExact('system.sw.os') ?? $find('system.sw.os[') ?? $find('system.uname');

        // Un agente Zabbix che comunica davvero riporta SEMPRE il proprio
        // hostname e sistema operativo - sono tra i pochi item che Zabbix
        // stesso considera obbligatori per un host Windows attivo. Se
        // entrambi sono vuoti e non c'e' neanche un totale RAM/disco (>0),
        // l'host esiste nella configurazione Zabbix ma non ha MAI inviato
        // un dato vero: e' diverso da "il PC sta bene" (0% di CPU/RAM
        // usata, disco 100% libero), che e' invece quello che il resto di
        // questo metodo calcolerebbe leggendo un "0" letterale come se
        // fosse una misura reale. Meglio dirlo chiaramente (nessuna
        // metrica) che mostrare un Rating 5/5 falso su un PC mai monitorato
        // per davvero.
        $hasRealTelemetry = filled($hostname) || filled($os) || filled($firmwareCurrent) || ($totalRam !== null && $totalRam > 0) || ($diskTotal !== null && $diskTotal > 0);
        if (! $hasRealTelemetry) {
            return [
                'os' => null,
                'architecture' => null,
                'computer_name' => null,
                'cpu_cores' => null,
                'process_count' => null,
                'network_speed' => null,
                'network_link_speed' => null,
                'network_adapter_max_speed' => null,
                'network_is_wifi' => false,
                'windows_updates_pending' => null,
                'network_errors' => null,
                'disk_free_gb' => null,
                'disk_total_gb' => null,
                'disk_free_percent' => null,
                'ram_total_gb' => null,
                'ram_used_gb' => null,
                'ram_free_gb' => null,
                'ram_used_percent' => null,
                'cpu_used_percent' => null,
                'firmware_current' => null,
                'firmware_latest' => null,
                'firmware_update_status' => 'unknown',
                'mac_address' => null,
                'no_telemetry' => true,
            ];
        }

        // MAC address (richiesto esplicitamente, 16/09/2026): serve a
        // confrontare un PC dell'agente Zeniith con lo stesso PC su Zabbix
        // per identificativo, non per nome - normalizzato (maiuscolo,
        // separatori tolti) per confrontarsi alla pari col MAC che il bot
        // raccoglie (NetworkAdapterMac, vedi monitor-local.ps1), che usa un
        // formato diverso a seconda del sistema operativo.
        $macAddress = $this->normalizedMacAddress((string) ($inventory['macaddress_a'] ?? ''));

        return [
            'os' => $os,
            'architecture' => $find('system.sw.arch'),
            'computer_name' => $hostname,
            'cpu_cores' => $number($findExact('system.cpu.num')) ?? $number($find('numberoflogicalprocessors')),
            'process_count' => $number($find('proc.num[')),
            // Fase 3 "Nuovi controlli PC" (15/09/2026, richiesto
            // esplicitamente): prima veniva sempre forzato in Gbps (un
            // 100 Mbps sarebbe apparso come "0.1 Gbps", illeggibile) - ora
            // distingue davvero 1 Gbps da 100 Mbps, come richiesto.
            'network_speed' => $this->formatNetworkSpeed($networkSpeed),
            'network_link_speed' => $this->formatNetworkSpeed($networkSpeed),
            'network_adapter_max_speed' => $this->formatNetworkSpeed($networkAdapterMaxSpeed),
            'network_is_wifi' => $isWifi,
            'windows_updates_pending' => $windowsUpdatesPending,
            'network_errors' => 0,
            'disk_free_gb' => $diskFree !== null ? $diskFree / 1073741824 : null,
            'disk_total_gb' => $diskTotal !== null ? $diskTotal / 1073741824 : null,
            'disk_free_percent' => $diskFreePercent,
            'ram_total_gb' => $totalRam !== null ? $totalRam / 1073741824 : null,
            'ram_used_gb' => ($totalRam !== null && $availableRam !== null) ? ($totalRam - $availableRam) / 1073741824 : null,
            'ram_free_gb' => $availableRam !== null ? $availableRam / 1073741824 : null,
            'ram_used_percent' => $usedRamPercent,
            'cpu_used_percent' => $cpuUsed,
            'firmware_current' => $firmwareCurrent,
            'firmware_latest' => $firmwareLatest,
            'firmware_update_status' => $firmwareUpdateStatus,
            'mac_address' => $macAddress,
        ];
    }

    /**
     * Uppercase, senza separatori (":"/"-"/"."), sempre 12 caratteri esadecimali
     * o null - stesso formato usato per il MAC raccolto dal bot (vedi
     * WindowsHostReportRenderer::normalizedMacAddress()), così i due lati si
     * confrontano alla pari indipendentemente da come ciascuna fonte lo scrive.
     */
    private function normalizedMacAddress(string $value): ?string
    {
        $normalized = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $value) ?? '');

        return strlen($normalized) === 12 ? $normalized : null;
    }

    private function normalizedSearchText(string $value): string
    {
        $value = strtr($value, [
            'à' => 'a',
            'è' => 'e',
            'é' => 'e',
            'ì' => 'i',
            'ò' => 'o',
            'ù' => 'u',
            'À' => 'a',
            'È' => 'e',
            'É' => 'e',
            'Ì' => 'i',
            'Ò' => 'o',
            'Ù' => 'u',
        ]);

        return strtolower($value);
    }

    /**
     * "1,0 Gbps" per una scheda gigabit, "100 Mbps" per una più lenta -
     * mai "0,1 Gbps" (illeggibile, richiesto esplicitamente il 15/09/2026
     * di distinguere davvero 1 Gbps da 100 Mbps). $bitsPerSecond arriva
     * già in bit/secondo dall'item Zabbix net.if.speed[...].
     */
    private function formatNetworkSpeed(?float $bitsPerSecond): ?string
    {
        return NetworkSpeedFormatter::format($bitsPerSecond);
    }

    /**
     * Get-NetAdapter.LinkSpeed NON è un numero in bit/secondo nonostante la
     * documentazione - è già una STRINGA formattata ("1 Gbps", "100 Mbps"),
     * stesso identico bug reale già trovato e documentato lato bot (vedi
     * ConvertTo-ZeniithLinkSpeedBps in monitor-local.ps1, 15/09/2026) -
     * stessa identica logica di parsing qui, per leggere l'item Zabbix
     * "Velocità link Ethernet" che restituisce questo stesso testo.
     */
    private function parseLinkSpeedString(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $normalized = str_replace(',', '.', trim($value));
        // Il marcatore "(WiFi)" aggiunto dallo script PowerShell (vedi
        // sopra) va tolto prima del match numerico - non fa parte del
        // valore di velocità in sé.
        $normalized = trim((string) preg_replace('/\(\s*wifi\s*\)$/i', '', $normalized));

        // Alcuni item PowerShell custom, in particolare "Velocità massima
        // scheda Ethernet", restituiscono solo il numero in Mbps
        // (es. "1000" o "10000") invece della stringa "1 Gbps". Se non lo
        // interpretiamo, il report mostra falsamente "capacita massima non
        // rilevata" pur avendo il dato Zabbix.
        if (is_numeric($normalized)) {
            return (float) $normalized * 1_000_000;
        }

        // Formato "ricezione/trasmissione" (richiesto esplicitamente,
        // 18/09/2026: lo script "Velocità link Ethernet" ora legge
        // $a.ReceiveLinkSpeed/$a.TransmitLinkSpeed separatamente invece
        // del solo $a.LinkSpeed, es. "1000/1000 Mbps" o "100/100 Mbps" -
        // senza questo ramo il parser sarebbe tornato null per tutti dopo
        // l'aggiornamento. Prendiamo il più basso dei due: è il vero
        // collo di bottiglia del collegamento se mai risultassero
        // asimmetrici, non una media che nasconderebbe il problema.
        if (preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*\/\s*([0-9]+(?:\.[0-9]+)?)\s*(gbps|mbps|kbps|bps)$/i', $normalized, $matches)) {
            $multiplier = $this->speedUnitMultiplier($matches[3]);

            return min((float) $matches[1], (float) $matches[2]) * $multiplier;
        }

        if (! preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*(gbps|mbps|kbps|bps)$/i', $normalized, $matches)) {
            return null;
        }

        return (float) $matches[1] * $this->speedUnitMultiplier($matches[2]);
    }

    private function speedUnitMultiplier(string $unit): int
    {
        return match (strtolower($unit)) {
            'gbps' => 1_000_000_000,
            'mbps' => 1_000_000,
            'kbps' => 1_000,
            'bps' => 1,
            default => 1,
        };
    }

    /**
     * Parsing del JSON restituito dall'item "Aggiornamenti Windows in
     * sospeso" - `[]` (nessun aggiornamento, PC aggiornato) è un valore
     * VERO, diverso da null (dato mai arrivato/script non ancora
     * eseguito): mai confondere i due casi. Nella pratica Zabbix/PowerShell
     * puo' salvare stringa vuota quando la ricerca Windows Update non ha
     * risultati (item supportato, lastvalue=""): anche quello significa
     * "nessun aggiornamento", non dato mancante. Un JSON malformato torna
     * null, mai un'eccezione che blocca l'intero report per un solo PC con
     * un dato sporco.
     *
     * PowerShell serializza UN SOLO aggiornamento come oggetto singolo
     * `{...}`, non array `[{...}]` (comportamento di ConvertTo-Json) - lo
     * script Zabbix lo previene già con `@(...)`, ma qui viene comunque
     * normalizzato in caso l'item non fosse ancora stato aggiornato con
     * quella correzione.
     *
     * @return list<array{title: string, severity: string|null, kb: string|null}>|null
     */
    private function parseWindowsUpdatesPending(?string $json): ?array
    {
        if ($json === null) {
            return null;
        }

        if (trim($json) === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return null;
        }

        // Un solo aggiornamento -> oggetto associativo con 'Title', non
        // una lista di oggetti: lo wrappiamo per trattarlo allo stesso modo.
        if (array_key_exists('Title', $decoded)) {
            $decoded = [$decoded];
        }

        return collect($decoded)
            ->filter(fn ($item): bool => is_array($item) && filled($item['Title'] ?? null))
            ->map(function (array $item): array {
                // Bug reale corretto il 18/09/2026 (caso reale: "prima
                // usciva" - il KB non era mai stato assente per davvero,
                // era un mismatch di nomi campo) - lo script PowerShell
                // scrive "KBArticleIds" (plurale, un ARRAY di stringhe tipo
                // ["2267602"], la forma nativa dell'API Windows Update),
                // non "KB"/"KBArticleID" come cercavamo. Stesso discorso
                // per la gravità: il campo reale è "MsrcSeverity", non
                // "Severity" (funzionava "per caso" solo perché il
                // ripiego a "Facoltativo" nascondeva il mismatch).
                $kbRaw = $item['KBArticleIds'] ?? $item['KB'] ?? $item['Kb'] ?? $item['kb'] ?? $item['KBArticleID'] ?? $item['KbArticleId'] ?? null;
                $kb = is_array($kbRaw)
                    ? collect($kbRaw)->filter(fn ($value): bool => filled($value))->implode(', ')
                    : $kbRaw;

                $severity = $item['MsrcSeverity'] ?? $item['Severity'] ?? null;
                $title = (string) $item['Title'];

                // "KBArticleIds" può restituire un array vuoto anche
                // quando il numero KB è comunque presente, scritto nel
                // TITOLO stesso (caso reale, 18/09/2026: "Aggiornamento
                // per Microsoft Defender Antivirus... - 4052623 KB
                // (versione...)" - array vuoto, ma il numero c'è, va solo
                // estratto dal testo invece di essere perso).
                if (! filled($kb) && preg_match('/(\d{5,8})\s*KB\b/i', $title, $matches) === 1) {
                    $kb = $matches[1];
                }

                return [
                    'title' => $title,
                    'severity' => filled($severity) ? (string) $severity : null,
                    'kb' => filled($kb) ? (string) $kb : null,
                ];
            })
            ->values()
            ->all();
    }

    /** @param list<array<string, mixed>> $items */
    private function firmwareValue(array $items, bool $latest): ?string
    {
        $qualifiers = $latest ? ['latest', 'available', 'target', 'expected'] : ['current', 'installed', 'version'];

        foreach ($items as $item) {
            $label = strtolower(($item['key_'] ?? '').' '.($item['name'] ?? ''));
            if (! str_contains($label, 'firmware')) {
                continue;
            }

            $isLatest = collect(['latest', 'available', 'target', 'expected'])->contains(fn (string $word): bool => str_contains($label, $word));
            if ($isLatest !== $latest || ! collect($qualifiers)->contains(fn (string $word): bool => str_contains($label, $word))) {
                continue;
            }

            $value = trim((string) ($item['lastvalue'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $inventory */
    private function inventoryFirmwareValue(array $inventory): ?string
    {
        foreach (['software_app_a', 'software_app_b', 'software_app_c', 'software'] as $field) {
            $value = trim((string) ($inventory[$field] ?? ''));
            if ($value !== '' && str_contains(strtolower($value), 'firmware')) {
                return trim((string) preg_replace('/^.*?firmware\s*[:=-]?\s*/i', '', $value));
            }
        }

        return null;
    }

    private function normalizedVersion(string $version): string
    {
        if (preg_match('/\d+(?:\.\d+)+/', $version, $matches) === 1) {
            return $matches[0];
        }

        return $version;
    }

    /** @param list<array<string, mixed>> $macros */
    private function firmwareMacroValue(array $macros): ?string
    {
        foreach ($macros as $macro) {
            $name = strtoupper((string) ($macro['macro'] ?? ''));
            if (! in_array($name, ['{$FIRMWARE.LATEST}', '{$FIRMWARE.TARGET}'], true)) {
                continue;
            }

            $value = trim((string) ($macro['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Stato PPPoE e traffico di UN servizio, letti dagli item Zabbix degli host del
     * gruppo della sede. Gli item si riconoscono per la username PPPoE nel nome o nella
     * chiave (es. `pppoe.status[zn000123]`, `net.if.in[<pppoe-zn000123>]`): nessuna
     * ricerca a tentoni su parole generiche come "session" o "bits", che in un gruppo con
     * più apparati confondono un servizio con l'altro. Un valore fermo da troppo tempo
     * (item non aggiornato) non è "online": è "unknown". Mai un'eccezione.
     *
     * @return array<string, mixed>
     */
    public function serviceMonitoring(CustomerSite $site, string $username): array
    {
        if (! $site->zabbix_url || ! $site->zabbix_host_group) {
            return ['is_configured' => false, 'ok' => false, 'status' => 'not_configured', 'message' => 'Zabbix non configurato per questa sede.'];
        }

        try {
            $groupId = $this->findGroupId($site, $site->zabbix_host_group);
            $hosts = $groupId === null ? [] : $this->call($site, 'host.get', ['output' => ['hostid'], 'groupids' => [$groupId]]);
            if ($groupId === null || $hosts === [] || $hosts === null) {
                return ['is_configured' => true, 'ok' => false, 'status' => 'missing_mapping', 'message' => "Nessun host nel gruppo Zabbix \"{$site->zabbix_host_group}\"."];
            }

            $items = $this->call($site, 'item.get', [
                'output' => ['itemid', 'name', 'key_', 'lastvalue', 'lastclock', 'units', 'value_type'],
                'hostids' => array_column($hosts, 'hostid'),
                'search' => ['name' => $username, 'key_' => $username],
                'searchByAny' => true,
                'limit' => 100,
            ]);
        } catch (Throwable $exception) {
            Log::warning('Zabbix non raggiungibile per il check tecnico del servizio.', ['customer_site_id' => $site->id, 'error' => $exception->getMessage()]);

            return ['is_configured' => true, 'ok' => false, 'status' => 'error', 'message' => 'Zabbix non raggiungibile.'];
        }

        $items = collect(is_array($items) ? $items : [])->map(fn (array $item): array => $this->serviceItemPayload($item));
        if ($items->isEmpty()) {
            return ['is_configured' => true, 'ok' => false, 'status' => 'missing_mapping', 'message' => "Nessun item Zabbix riferito a {$username} negli host del gruppo."];
        }

        $isTraffic = fn (array $item): bool => $item['units'] === 'bps' || preg_match('/net\.if|traffic|bits/i', $item['name'].' '.$item['key']) === 1;
        $traffic = $items->filter($isTraffic)->values();
        $state = $items->reject($isTraffic)->first(fn (array $item): bool => preg_match('/pppoe|session|online|status|state|active/i', $item['name'].' '.$item['key']) === 1);

        $status = match (true) {
            $state === null => 'unknown',
            $state['stale'] => 'unknown',
            $state['online'] => 'online',
            default => 'offline',
        };

        return [
            'is_configured' => true,
            'ok' => true,
            'status' => $status,
            'message' => match ($status) {
                'online' => 'PPPoE online secondo Zabbix.',
                'offline' => 'PPPoE offline secondo Zabbix.',
                default => $state === null ? 'Nessun item di stato PPPoE in Zabbix per questo servizio.' : 'Il valore Zabbix non si aggiorna da troppo tempo: stato non affidabile.',
            },
            'state' => $state,
            'traffic' => $traffic->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function serviceItemPayload(array $item): array
    {
        $raw = trim((string) ($item['lastvalue'] ?? ''));
        $clock = (int) ($item['lastclock'] ?? 0);
        $units = (string) ($item['units'] ?? '');

        return [
            'name' => (string) ($item['name'] ?? ''),
            'key' => (string) ($item['key_'] ?? ''),
            'value' => $raw,
            'units' => $units,
            'human' => $units === 'bps' && is_numeric($raw) ? NetworkSpeedFormatter::format((float) $raw) : trim($raw.' '.$units),
            'updated_at' => $clock > 0 ? Carbon::createFromTimestamp($clock)->toDateTimeString() : null,
            'stale' => $clock === 0 || $clock < now()->subMinutes(15)->timestamp,
            'online' => in_array(strtolower($raw), ['up', 'online', 'true', 'yes', 'active'], true) || (is_numeric($raw) && (float) $raw > 0),
        ];
    }

    private function findGroupId(CustomerSite $site, string $groupName): ?string
    {
        return Cache::remember(
            'zabbix.group_id.'.$site->id.'.'.$site->updated_at?->timestamp.'.'.sha1($groupName),
            now()->addMinute(),
            function () use ($site, $groupName): ?string {
                $groups = $this->call($site, 'hostgroup.get', [
                    'output' => ['groupid', 'name'],
                    'filter' => ['name' => [$groupName]],
                ]);

                return $groups[0]['groupid'] ?? null;
            },
        );
    }

    /** @param  array<string, mixed>  $params */
    private function call(CustomerSite $site, string $method, array $params): mixed
    {
        $httpResponse = Http::acceptJson()
            ->withHeaders(['Content-Type' => 'application/json-rpc'])
            ->when($site->zabbix_auth_token, fn ($http) => $http->withToken($site->zabbix_auth_token))
            ->connectTimeout(5)
            ->timeout(30)
            ->post($site->zabbix_url, [
                'jsonrpc' => '2.0',
                'method' => $method,
                'params' => $params,
                'id' => 1,
            ]);

        $response = $httpResponse->json();

        // Zabbix scrive il vero motivo dell'errore nel corpo JSON-RPC
        // anche quando risponde con uno status HTTP non-2xx - ->throw()
        // prima di leggere il corpo perdeva quel messaggio.
        if (isset($response['error'])) {
            throw new \RuntimeException("Zabbix API error [{$method}]: ".($response['error']['data'] ?? $response['error']['message'] ?? 'errore sconosciuto'));
        }

        if ($httpResponse->failed()) {
            throw new \RuntimeException("Zabbix HTTP error [{$method}] status={$httpResponse->status()}: ".substr($httpResponse->body(), 0, 500));
        }

        return $response['result'] ?? null;
    }

    /**
     * history.get() suddiviso in blocchi GIORNALIERI - bug reale corretto
     * il 18/09/2026 (cliente "De Prova", host PC-PROVA10): Zabbix salva la
     * descrizione COMPLETA (decine di righe di testo) per ogni evento
     * Security, e un host rumoroso può generarne centinaia al giorno
     * (autenticazioni macchina/servizio automatiche, non solo utenti
     * reali) - una query di un mese intero su più host esauriva la
     * memoria del frontend Zabbix (HTTP 500 a corpo vuoto, riprodotto con
     * curl diretto bypassando l'app). Blocchi settimanali non bastavano;
     * quelli giornalieri restano sotto il limite.
     *
     * @param  list<string>  $itemIds
     * @return list<array<string, mixed>>
     */
    /**
     * Come historyGetChunked(), ma interroga un HOST alla volta invece di
     * tutti insieme (richiesto da un caso reale, 18/09/2026: un cliente
     * con molti PC continuava a dare "history.get status=500" - risposta
     * vuota da Zabbix - anche con il chunking giornaliero, perché un solo
     * host "rumoroso" (centinaia di eventi macchina Kerberos 4624/4634 al
     * giorno, ciascuno con testo esteso in italiano) basta a far
     * traboccare il processo PHP del frontend Zabbix quando è ancora
     * mescolato con gli item di TUTTI gli altri host nella stessa
     * richiesta). Isolare ogni host nella propria richiesta tiene quello
     * rumoroso confinato, mentre tutti gli altri restano richieste
     * piccole ed economiche.
     *
     * @param  array<string, list<int|string>>  $itemIdsByHostId
     */
    private function historyGetChunkedPerHost(CustomerSite $site, array $itemIdsByHostId, CarbonInterface $from, CarbonInterface $to, int $limit): array
    {
        $history = [];
        foreach ($itemIdsByHostId as $hostItemIds) {
            array_push($history, ...$this->historyGetChunked($site, $hostItemIds, $from, $to, $limit));
        }

        return $history;
    }

    private function historyGetChunked(CustomerSite $site, array $itemIds, CarbonInterface $from, CarbonInterface $to, int $limit): array
    {
        if ($itemIds === []) {
            return [];
        }

        $history = [];
        $chunkStart = $from->clone()->startOfDay();
        $periodEnd = $to->clone()->endOfDay();

        while ($chunkStart->lessThanOrEqualTo($periodEnd)) {
            // Carbon::min() restituisce lo STESSO oggetto (non una copia)
            // quando è quello minore - un clone() qui è obbligatorio,
            // altrimenti l'addSecond() sotto muta $periodEnd stesso
            // sull'ultimo blocco e il ciclo non termina mai.
            $dayEnd = $chunkStart->clone()->endOfDay();
            $chunkEnd = ($dayEnd->lessThan($periodEnd) ? $dayEnd : $periodEnd)->clone();

            $chunk = $this->call($site, 'history.get', [
                'output' => 'extend',
                'itemids' => $itemIds,
                'history' => 2,
                'time_from' => $chunkStart->timestamp,
                'time_till' => $chunkEnd->timestamp,
                'sortfield' => 'clock',
                'sortorder' => 'ASC',
                'limit' => $limit,
            ]) ?? [];

            array_push($history, ...$chunk);
            $chunkStart = $chunkEnd->addSecond();
        }

        return $history;
    }

    private function notConfigured(): array
    {
        return [
            'is_configured' => false,
            'message' => 'Nessun apparato o parametro di rete configurato.',
        ];
    }
}
