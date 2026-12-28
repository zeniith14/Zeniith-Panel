<?php

namespace Modules\IspProvisioning\Services;

use App\Services\FreeRadiusService;
use App\Services\ZabbixApiService;
use Modules\IspProvisioning\Contracts\NasSessionReader;
use Modules\IspProvisioning\Contracts\NasTrafficReader;
use Modules\IspProvisioning\Contracts\PingRunner;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkBrasManagementIp;
use App\Models\SiteAssignment;
use App\Services\Network\NetworkProbeException;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Controllo operativo di un servizio del cliente: stato PPPoE e sessioni (FreeRADIUS,
 * sola lettura), ping dal server e traffico istantaneo letto dal BRAS,
 * più il check tecnico completo che interroga direttamente il BRAS.
 *
 * Ogni metodo restituisce sempre un array con `ok`, `status` e `message`: un guasto
 * dell'integrazione non è mai un'eccezione fino alla pagina.
 */
class ServiceControlService
{
    public function __construct(
        private readonly FreeRadiusService $radius,
        private readonly PingRunner $pinger,
        private readonly NasTrafficReader $traffic,
        private readonly NasSessionReader $nasSession,
        private readonly ZabbixApiService $zabbix,
    ) {}

    public function pppoeUsername(SiteAssignment $assignment): ?string
    {
        $username = trim((string) $assignment->ipAssignment?->pppoe_username);

        return $username !== '' ? $username : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(SiteAssignment $assignment): array
    {
        $username = $this->pppoeUsername($assignment);
        if ($username === null) {
            return ['ok' => false, 'status' => 'missing_username', 'message' => 'Il servizio non ha una username PPPoE.'];
        }
        if (! $this->radius->isEnabled()) {
            return ['ok' => false, 'status' => 'not_configured', 'username' => $username, 'message' => 'FreeRADIUS non configurato o disabilitato.'];
        }

        try {
            $sessions = $this->radius->activeSessionsForUsername($username);
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'status' => 'error', 'username' => $username, 'message' => 'Errore di lettura da FreeRADIUS.'];
        }

        $live = $sessions->reject(fn (array $session) => $session['stale']);
        $first = $live->first();
        $status = match (true) {
            $first !== null => 'online',
            $sessions->isNotEmpty() => 'unknown',
            default => 'offline',
        };

        return [
            'ok' => true,
            'status' => $status,
            'username' => $username,
            'framed_ip' => $first['framed_ip'] ?? null,
            'nas_ip' => $first['nas_ip'] ?? null,
            'started_at' => $first['started_at'] ?? null,
            'duration' => (int) ($first['duration'] ?? 0),
            'active_count' => $live->count(),
            'message' => match ($status) {
                'online' => 'Sessione PPPoE aperta.',
                'unknown' => 'Sessione aperta ma senza aggiornamenti da troppo tempo: stato non affidabile.',
                default => 'Nessuna sessione PPPoE aperta.',
            },
        ];
    }

    /**
     * Sessioni dal primo del mese corrente.
     *
     * @return array<string, mixed>
     */
    public function sessions(SiteAssignment $assignment, ?Carbon $from = null): array
    {
        $from ??= now()->startOfMonth();
        $empty = ['rows' => [], 'totals' => $this->radius->sessionTotals(collect())];

        $username = $this->pppoeUsername($assignment);
        if ($username === null) {
            return [...$empty, 'ok' => false, 'status' => 'missing_username', 'message' => 'Il servizio non ha una username PPPoE.'];
        }
        if (! $this->radius->isEnabled()) {
            return [...$empty, 'ok' => false, 'status' => 'not_configured', 'username' => $username, 'message' => 'FreeRADIUS non configurato o disabilitato.'];
        }

        try {
            $sessions = $this->radius->sessionsForUsernameFrom($username, $from);
        } catch (Throwable $e) {
            report($e);

            return [...$empty, 'ok' => false, 'status' => 'error', 'username' => $username, 'message' => 'Errore di lettura da FreeRADIUS.'];
        }

        return [
            'ok' => true,
            'status' => 'ok',
            'username' => $username,
            'from' => $from->toDateString(),
            'rows' => $sessions->values()->all(),
            'totals' => $this->radius->sessionTotals($sessions),
            'message' => 'Sessioni dal '.$from->format('d/m/Y').' lette da FreeRADIUS.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(SiteAssignment $assignment): array
    {
        $ip = $this->serviceIp($assignment);
        if ($ip === null) {
            return ['ok' => false, 'status' => 'missing_ip', 'message' => 'IP del servizio non disponibile (né sessione attiva né IP assegnato).'];
        }

        $result = $this->pinger->ping($ip);
        if (! $result['available']) {
            return ['ok' => false, 'status' => 'unavailable', 'ip' => $ip, 'message' => 'Il comando ping non è disponibile sul server.'];
        }

        return [
            'ok' => $result['ok'],
            'status' => $result['ok'] ? 'ok' : 'error',
            'ip' => $ip,
            'latency_ms' => $result['latency_ms'],
            'packet_loss' => $result['packet_loss'],
            'raw' => $result['raw'],
            'message' => $result['ok'] ? 'Ping riuscito.' : 'Ping non riuscito.',
        ];
    }

    /**
     * Traffico istantaneo dal BRAS che regge la sessione.
     *
     * @return array<string, mixed>
     */
    public function traffic(SiteAssignment $assignment): array
    {
        $status = $this->status($assignment);
        if (($status['status'] ?? null) !== 'online') {
            return ['ok' => false, 'status' => 'offline', 'message' => $status['ok'] ?? false ? 'Nessuna sessione PPPoE attiva: niente traffico da leggere.' : ($status['message'] ?? 'Stato non disponibile.')];
        }

        $nas = $this->nasForIp((string) $status['nas_ip']);
        if ($nas === null) {
            return ['ok' => false, 'status' => 'nas_not_found', 'nas_ip' => $status['nas_ip'], 'message' => "Nessun BRAS registrato con l'IP di gestione {$status['nas_ip']}."];
        }
        if (blank($nas->api_username) || blank($nas->api_password)) {
            return ['ok' => false, 'status' => 'nas_no_credentials', 'nas' => $nas->name, 'message' => "Il BRAS {$nas->name} non ha credenziali API configurate."];
        }

        return $this->trafficFromNas($nas, (string) $status['nas_ip'], $status['username']);
    }

    /**
     * Check tecnico completo di un servizio: sessione e ping letti direttamente dal BRAS
     * (con ripiego su FreeRADIUS e sul ping del server), traffico istantaneo e stato Radius.
     *
     * @return array<string, mixed>
     */
    public function check(SiteAssignment $assignment): array
    {
        $radius = $this->status($assignment);
        $username = $this->pppoeUsername($assignment);
        if ($username === null) {
            return ['ok' => false, 'status' => 'missing_username', 'message' => 'Il servizio non ha una username PPPoE.'];
        }

        $nasIp = $radius['nas_ip'] ?? $this->lastNasIp($username);
        $nas = $nasIp !== null ? $this->nasForIp($nasIp) : null;
        $usable = $nas !== null && filled($nas->api_username) && filled($nas->api_password);
        $unavailable = match (true) {
            $nasIp === null => 'BRAS sconosciuto: nessuna sessione recente su FreeRADIUS.',
            $nas === null => "Nessun BRAS registrato con l'IP di gestione {$nasIp}.",
            ! $usable => "Il BRAS {$nas->name} non ha credenziali API configurate.",
            default => null,
        };

        $pppoe = $this->checkPppoe($nas, $nasIp, $usable, $unavailable, $username, $radius);
        $online = ($pppoe['status'] ?? null) === 'online';
        $ip = $pppoe['address'] ?? $radius['framed_ip'] ?? $assignment->ipAssignment?->ipAddress?->address;

        return [
            'ok' => true,
            'status' => 'ok',
            'username' => $username,
            'nas' => ['name' => $nas?->name, 'ip' => $nasIp],
            'pppoe' => $pppoe,
            'traffic' => $usable && $online
                ? $this->trafficFromNas($nas, (string) $nasIp, $username)
                : ['ok' => false, 'status' => 'offline', 'message' => $usable ? 'Nessuna sessione PPPoE attiva: niente traffico da leggere.' : (string) $unavailable],
            'ping' => $this->checkPing($assignment, $nas, $nasIp, $usable, $ip),
            'radius' => $radius,
        ];
    }

    /**
     * @param  array<string, mixed>  $radius
     * @return array<string, mixed>
     */
    private function checkPppoe(?NetworkAccessServer $nas, ?string $nasIp, bool $usable, ?string $unavailable, string $username, array $radius): array
    {
        if (! $usable) {
            // Senza BRAS interrogabile resta solo quello che dice FreeRADIUS.
            return ['ok' => false, 'status' => $radius['status'] ?? 'unavailable', 'source' => 'freeradius', 'address' => $radius['framed_ip'] ?? null, 'message' => $unavailable];
        }

        try {
            $session = $this->nasSession->pppoeSession($nasIp, $nas->api_port ?: ($nas->api_ssl ? 8729 : 8728), $nas->api_username, $nas->api_password, $nas->api_ssl, $username);
        } catch (NetworkProbeException $e) {
            return ['ok' => false, 'status' => 'error', 'source' => 'bras', 'message' => $e->getMessage()];
        }

        if ($session === []) {
            return ['ok' => true, 'status' => 'offline', 'source' => 'bras', 'message' => 'Nessuna sessione PPPoE attiva.'];
        }

        return ['ok' => true, 'status' => 'online', 'source' => 'bras', 'message' => 'Sessione PPPoE attiva.', ...$session];
    }

    /**
     * Ping dal BRAS; se non è interrogabile, dal server.
     *
     * @return array<string, mixed>
     */
    private function checkPing(SiteAssignment $assignment, ?NetworkAccessServer $nas, ?string $nasIp, bool $usable, ?string $ip): array
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return ['ok' => false, 'status' => 'missing_ip', 'message' => 'IP del servizio non disponibile (né sessione attiva né IP assegnato).'];
        }
        if (! $usable) {
            return [...$this->ping($assignment), 'source' => 'server'];
        }

        try {
            $result = $this->nasSession->ping((string) $nasIp, $nas->api_port ?: ($nas->api_ssl ? 8729 : 8728), $nas->api_username, $nas->api_password, $nas->api_ssl, $ip);
        } catch (NetworkProbeException $e) {
            return ['ok' => false, 'status' => 'error', 'source' => 'bras', 'ip' => $ip, 'message' => $e->getMessage()];
        }

        $ok = $result['received'] > 0;

        return ['ok' => $ok, 'status' => $ok ? 'ok' : 'error', 'source' => 'bras', 'ip' => $ip, ...$result, 'message' => $ok ? "Ping da {$nas->name} riuscito." : "Ping da {$nas->name} non riuscito."];
    }

    /**
     * @return array<string, mixed>
     */
    private function trafficFromNas(NetworkAccessServer $nas, string $nasIp, string $username): array
    {
        try {
            $reading = $this->traffic->pppoeTraffic(
                $nasIp, $nas->api_port ?: ($nas->api_ssl ? 8729 : 8728), $nas->api_username, $nas->api_password, $nas->api_ssl, $username,
            );
        } catch (NetworkProbeException $e) {
            return ['ok' => false, 'status' => 'error', 'reason' => $e->reason, 'nas' => $nas->name, 'message' => $e->getMessage()];
        }

        return ['ok' => true, 'status' => 'ok', 'nas' => $nas->name, ...$reading, 'message' => 'Traffico letto dal BRAS.'];
    }

    /**
     * Stato PPPoE e traffico dello stesso servizio letti da Zabbix (host del gruppo della sede).
     *
     * @return array<string, mixed>
     */
    public function zabbixMonitoring(SiteAssignment $assignment): array
    {
        $username = $this->pppoeUsername($assignment);
        if ($username === null) {
            return ['is_configured' => true, 'ok' => false, 'status' => 'missing_username', 'message' => 'Il servizio non ha una username PPPoE.'];
        }

        return $assignment->site !== null
            ? $this->zabbix->serviceMonitoring($assignment->site, $username)
            : ['is_configured' => false, 'ok' => false, 'status' => 'not_configured', 'message' => 'Il servizio non ha una sede.'];
    }

    /** IP del BRAS dell'ultima sessione (anche chiusa) degli ultimi 30 giorni. */
    private function lastNasIp(string $username): ?string
    {
        if (! $this->radius->isEnabled()) {
            return null;
        }

        try {
            return $this->radius->sessionsForUsernameFrom($username, now()->subDays(30), 1)->first()['nas_ip'] ?? null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** IP su cui fare ping: quello della sessione attiva, altrimenti l'IP assegnato al servizio. */
    private function serviceIp(SiteAssignment $assignment): ?string
    {
        $live = $this->status($assignment)['framed_ip'] ?? null;
        $ip = $live ?: $assignment->ipAssignment?->ipAddress?->address;

        return $ip !== null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $ip : null;
    }

    private function nasForIp(string $ip): ?NetworkAccessServer
    {
        return NetworkAccessServer::query()->where('management_ip', $ip)->first()
            ?? NetworkBrasManagementIp::query()->where('management_ip', $ip)->with('networkAccessServer')->first()?->networkAccessServer;
    }
}
