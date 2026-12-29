<?php

namespace Modules\VoipUcm\Services;

use App\Events\CallRecorded;
use App\Models\CustomerSite;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\VoipUcm\Models\UcmExtension;
use Throwable;

/**
 * Wrapper per l'integrazione col centralino Grandstream UCM (telefonia),
 * via il suo "CDR API" (https://documentation.grandstream.com/knowledge-base/cdr-rec-api/).
 *
 * REGOLA ASSOLUTA, stessa di ZabbixApiService: interamente opzionale. Una
 * sede senza ucm_url/ucm_username configurati (CustomerSite::
 * hasUcmIntegration()) deve poter passare per questo service senza mai
 * generare un'eccezione - stesso principio per un UCM configurato ma
 * irraggiungibile: mai un'eccezione che risale fino al report, solo un log
 * e un risultato vuoto.
 */
class UcmApiService
{
    /**
     * Statistiche chiamate per estensione nel periodo, SOLO per le
     * estensioni mappate in UcmExtension per questa sede (il CDR da solo
     * conosce solo i numeri, mai chi ci sta dietro - vedi UcmExtension).
     *
     * @return array<string, array{employee_name: string, machine_id: int|null, incoming: int, outgoing: int, missed: int, missed_ring_seconds: int}>
     */
    public function callStatsForGroup(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        if (! $site->hasUcmIntegration()) {
            return [];
        }

        try {
            $extensions = $site->ucmExtensions()->get();
            if ($extensions->isEmpty()) {
                return [];
            }

            $stats = $extensions->mapWithKeys(fn (UcmExtension $extension): array => [
                $extension->extension => [
                    'employee_name' => $extension->employee_name,
                    'machine_id' => $extension->machine_id,
                    'incoming' => 0,
                    'outgoing' => 0,
                    'missed' => 0,
                    'missed_ring_seconds' => 0,
                ],
            ])->all();

            foreach ($this->fetchAllRecords($site, $from, $to) as $record) {
                $caller = (string) ($record['caller'] ?? $record['src'] ?? '');
                $callee = (string) ($record['callee'] ?? $record['dst'] ?? '');
                $duration = (int) ($record['duration'] ?? 0);
                $billsec = (int) ($record['billsec'] ?? 0);
                $answered = $billsec > 0 || strtoupper((string) ($record['disposition'] ?? '')) === 'ANSWERED';

                if (isset($stats[$caller])) {
                    $stats[$caller]['outgoing']++;
                }

                if (isset($stats[$callee])) {
                    if ($answered) {
                        $stats[$callee]['incoming']++;
                    } else {
                        // Chiamata rifiutata/persa: nessuna conversazione
                        // (billsec=0), la "duration" totale è quanto ha
                        // squillato prima di fermarsi.
                        $stats[$callee]['missed']++;
                        $stats[$callee]['missed_ring_seconds'] += max(0, $duration - $billsec);
                    }
                }
            }

            return $stats;
        } catch (Throwable $exception) {
            Log::warning('UCM non raggiungibile per le statistiche chiamate.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Annuncia con l'evento CallRecorded le chiamate tra un interno (meno di
     * 6 cifre) e un numero esterno. Quelle tra interni non interessano.
     */
    public function announceCalls(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): int
    {
        $timezone = (string) config('voip-ucm.call_log.timezone');
        $announced = 0;

        foreach ($this->fetchAllRecords($site, $from, $to) as $record) {
            $source = (string) ($record['src'] ?? $record['caller'] ?? '');
            $destination = (string) ($record['dst'] ?? $record['callee'] ?? '');
            $start = (string) ($record['start'] ?? $record['startTime'] ?? '');
            $external = fn (string $number): bool => strlen((string) preg_replace('/\D/', '', $number)) >= 6;

            if ($start === '' || $external($source) === $external($destination)) {
                continue;
            }

            $incoming = $external($source);
            $seconds = (int) ($record['billsec'] ?? 0);
            $id = (string) ($record['uniqueid'] ?? $record['AcctId'] ?? '');

            CallRecorded::dispatch(
                "ucm-{$site->id}-".($id !== '' ? $id : hash('sha256', "{$source}|{$destination}|{$start}")),
                $incoming ? $source : $destination,
                $incoming,
                Carbon::parse($start, $timezone)->utc(),
                $seconds,
                $seconds > 0 || strtoupper((string) ($record['disposition'] ?? '')) === 'ANSWERED',
                $incoming ? $destination : $source,
            );
            $announced++;
        }

        return $announced;
    }

    /**
     * Elenco DAL CENTRALINO STESSO degli interni configurati (numero,
     * nome, stato, IP del telefono registrato) - API generale UCM
     * (https://documentation.grandstream.com/knowledge-base/https-api/),
     * DIVERSA dal CDR API (endpoint, porta e autenticazione diversi:
     * challenge/login/cookie invece di digest auth). Serve per la pagina
     * di collegamento interno -> PC: mostra a schermo gli interni VERI
     * invece di doverli scrivere a mano, e l'IP del telefono aiuta a
     * riconoscere quale postazione è (stessa rete/reparto del PC).
     *
     * @return list<array{extension: string, fullname: ?string, status: ?string, addr: ?string}>
     */
    public function listExtensions(CustomerSite $site): array
    {
        if (! $site->hasUcmIntegration()) {
            return [];
        }

        try {
            $endpoint = 'https://'.$site->ucm_url.':'.($site->ucm_api_port ?: 8089).'/api';

            $challenge = Http::connectTimeout(5)->timeout(15)->post($endpoint, [
                'request' => ['action' => 'challenge', 'user' => $site->ucm_username, 'version' => '1.0'],
            ])->throw()->json('response.challenge');

            if (blank($challenge)) {
                return [];
            }

            $token = md5($challenge.$site->ucm_password);
            $cookie = Http::connectTimeout(5)->timeout(15)->post($endpoint, [
                'request' => ['action' => 'login', 'user' => $site->ucm_username, 'token' => $token],
            ])->throw()->json('response.cookie');

            if (blank($cookie)) {
                return [];
            }

            $accounts = Http::connectTimeout(5)->timeout(15)->post($endpoint, [
                'request' => [
                    'action' => 'listAccount',
                    'cookie' => $cookie,
                    'options' => 'extension,fullname,status,addr',
                    'page' => '1',
                    'item_num' => '200',
                    'sidx' => 'extension',
                    'sord' => 'asc',
                ],
            ])->throw()->json('response.account');

            return is_array($accounts) ? $accounts : [];
        } catch (Throwable $exception) {
            Log::warning('UCM non raggiungibile per l\'elenco interni.', [
                'customer_site_id' => $site->id,
                'error' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Il CDR API pagina a un massimo di 1000 record per chiamata
     * (numRecords/offset) - un tetto duro a 20 pagine (20.000 record)
     * evita un ciclo infinito o un uso di memoria eccessivo su una sede
     * con un volume di chiamate anomalo, stesso principio già adottato
     * per gli eventi di sicurezza lato agente Windows.
     *
     * @return list<array<string, mixed>>
     */
    private function fetchAllRecords(CustomerSite $site, CarbonInterface $from, CarbonInterface $to): array
    {
        $all = [];
        $offset = 0;
        $numRecords = 1000;

        for ($page = 0; $page < 20; $page++) {
            $response = $this->call($site, [
                'startTime' => $from->toIso8601String(),
                'endTime' => $to->toIso8601String(),
                'format' => 'json',
                'numRecords' => $numRecords,
                'offset' => $offset,
            ]);

            // La forma esatta della busta JSON non è documentata in modo
            // uniforme (varia con la versione firmware) - proviamo le
            // chiavi note prima di arrenderci.
            $batch = $response['cdr'] ?? $response['data'] ?? $response['records'] ?? (array_is_list($response) ? $response : []);
            if (! is_array($batch) || $batch === []) {
                break;
            }

            $all = [...$all, ...$batch];
            $offset += $numRecords;

            if (count($batch) < $numRecords) {
                break;
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    private function call(CustomerSite $site, array $params): array
    {
        $port = $site->ucm_port ?: 8443;
        $url = "https://{$site->ucm_url}:{$port}/cdrapi";

        $response = Http::withDigestAuth((string) $site->ucm_username, (string) $site->ucm_password)
            ->connectTimeout(5)
            ->timeout(20)
            ->get($url, $params)
            ->throw();

        return $response->json() ?? [];
    }
}
