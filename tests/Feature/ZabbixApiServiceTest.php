<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Services\ZabbixApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ZabbixApiServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ZabbixApiService
    {
        return app(ZabbixApiService::class);
    }

    public function test_find_host_for_machine_returns_null_when_the_site_has_no_zabbix_configured(): void
    {
        $site = CustomerSite::factory()->create(['zabbix_url' => null, 'zabbix_host_group' => null]);

        $this->assertNull($this->service()->findHostForMachine($site, 'PC-01'));
        Http::assertNothingSent();
    }

    public function test_host_status_is_cached_to_avoid_repeated_zabbix_requests(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Gruppo test',
        ]);
        $requests = 0;
        Http::fake(function ($request) use (&$requests) {
            $requests++;

            return match (true) {
                str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '1']], 'id' => 1]),
                str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['hostid' => '10', 'status' => '0']], 'id' => 1]),
                default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            };
        });

        $firstStatus = $this->service()->getHostStatus($site);
        $secondStatus = $this->service()->getHostStatus($site);

        $this->assertSame($firstStatus, $secondStatus);
        $this->assertSame(3, $requests);
    }

    public function test_find_host_for_machine_returns_the_host_and_its_metrics(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
            'zabbix_auth_token' => 'secret-token',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'WIN-SERVER02', 'name' => 'WIN-SERVER02', 'status' => '0',
                'interfaces' => [['ip' => '192.168.16.106']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['key_' => 'vm.memory.size[total]', 'lastvalue' => '4294967296'],
                ['key_' => 'vm.memory.size[available]', 'lastvalue' => '1073741824'],
                ['key_' => 'system.cpu.util[,idle]', 'lastvalue' => '94'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'WIN-SERVER02');

        $this->assertNotNull($host);
        $this->assertSame('101', $host['hostid']);
        $this->assertSame('192.168.16.106', $host['interfaces'][0]['ip']);
        $this->assertEqualsWithDelta(75.0, $host['metrics']['ram_used_percent'], 0.1);
        $this->assertSame(6.0, $host['metrics']['cpu_used_percent']);

        Http::assertSent(fn ($request): bool => $request->hasHeader('Authorization', 'Bearer secret-token'));
    }

    /**
     * Bug reale corretto il 18/09/2026 (caso reale: DESKTOP-PROVA01
     * mostrava "2,5 Gbps" nel report pur non avendo NESSUN valore
     * sull'item "Velocità link Ethernet" su Zabbix) - richiesto
     * esplicitamente: "io voglio la velocità della linea ethernet... a
     * QUANTO sta ANDANDO" - net.if.speed[...] è un item nativo Zabbix
     * meno affidabile (riflette la velocità NOMINALE dichiarata dalla
     * scheda, non quella realmente negoziata) e non deve mai essere
     * usato come sostituto dello script dedicato, nemmeno quando quello
     * script non ha risposto: meglio "dato non disponibile" onesto che
     * un numero preso dalla fonte sbagliata.
     */
    public function test_network_speed_never_falls_back_to_the_native_net_if_speed_item(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'DESKTOP-PROVA01', 'name' => 'DESKTOP-PROVA01', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-PROVA01'],
                // Item nativo Zabbix con un valore reale (2,5 Gbps
                // nominali) - MAI usato come velocità di rete.
                ['name' => 'Interface Intel(R) Ethernet Connection: Speed', 'key_' => 'net.if.speed[if1]', 'lastvalue' => '2500000000'],
                // "Velocità link Ethernet" non ha risposto per questo
                // host: assente dall'elenco item, come su Zabbix.
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-PROVA01');

        $this->assertNull($host['metrics']['network_speed']);
        $this->assertNull($host['metrics']['network_link_speed']);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "aggiungi quel net if speed
     * se [il nostro] item... non arriva... usiamo quello") -
     * net.if.speed[...] resta un fallback valido, ma SOLO per la
     * capacità massima della scheda (quando "Velocità massima scheda
     * Ethernet" non ha risposto), mai per la velocità di link negoziata.
     */
    public function test_native_net_if_speed_is_used_as_fallback_for_the_adapter_max_speed_only(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'DESKTOP-PROVA01', 'name' => 'DESKTOP-PROVA01', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-PROVA01'],
                // Né "Velocità link Ethernet" né "Velocità massima
                // scheda Ethernet" hanno risposto per questo host - solo
                // l'item nativo Zabbix ha un valore.
                ['name' => 'Interface Intel(R) Ethernet Connection: Speed', 'key_' => 'net.if.speed[if1]', 'lastvalue' => '2500000000'],
                ['name' => 'Interface VMware Virtual Ethernet Adapter: Speed', 'key_' => 'net.if.speed[if2]', 'lastvalue' => '10000000000'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-PROVA01');

        // La velocità di link resta non disponibile (mai da net.if.speed).
        $this->assertNull($host['metrics']['network_link_speed']);
        // La capacità massima invece sì, con l'esclusione delle virtuali.
        $this->assertSame('2,5 Gbps', $host['metrics']['network_adapter_max_speed']);
    }

    /**
     * Item "Velocità link Ethernet" (system.run[], richiesto esplicitamente,
     * 16/09/2026): lo script PowerShell già seleziona lui stesso la scheda
     * fisica attiva e restituisce Mbps come testo - quando presente deve
     * vincere sul calcolo net.if.speed[...] (più affidabile, un solo dato
     * pulito invece di dover dedurre la scheda giusta dal nome dell'item).
     */
    public function test_powershell_network_speed_item_wins_over_net_if_speed_items(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-PROVA10', 'name' => 'PC-PROVA10', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-PROVA10'],
                // Vecchio calcolo direbbe 10 Gbps (scheda virtuale con
                // velocità dichiarata più alta) - il nuovo item deve vincere.
                ['name' => 'Interface VMware Virtual Ethernet Adapter: Speed', 'key_' => 'net.if.speed[if1]', 'lastvalue' => '10000000000'],
                [
                    'name' => 'Velocità link Ethernet',
                    'key_' => 'system.run[powershell.exe -NoProfile -Command "(Get-NetAdapter | Where-Object {$_.Status -eq \'Up\' -and $_.InterfaceDescription -notmatch \'Tailscale|Virtual|VPN|Hyper-V\'} | Select-Object -First 1).LinkSpeed"]',
                    // Get-NetAdapter.LinkSpeed è già una stringa formattata
                    // ("1 Gbps"), non un numero grezzo - bug reale già
                    // trovato lato bot (ConvertTo-ZeniithLinkSpeedBps).
                    'lastvalue' => '1 Gbps',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-PROVA10');

        $this->assertSame('1,0 Gbps', $host['metrics']['network_speed']);
    }

    /**
     * Il valore VERO che interessa (richiesto esplicitamente, 16/09/2026:
     * "non volevo lo speed ma linkspeed... effettivamente lui quando sta
     * andando"): la velocità di link NEGOZIATA in questo momento, che può
     * essere più bassa della capacità massima della scheda (es. un cavo
     * o una porta switch difettosa limita una scheda da 1 Gbps a 100 Mbps).
     */
    public function test_powershell_link_speed_item_reports_a_negotiated_speed_lower_than_nic_capacity(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-CAVO-VECCHIO', 'name' => 'PC-CAVO-VECCHIO', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-CAVO-VECCHIO'],
                [
                    'name' => 'Velocità link Ethernet',
                    'key_' => 'system.run[powershell.exe -NoProfile -Command "(Get-NetAdapter | Where-Object {$_.Status -eq \'Up\' -and $_.InterfaceDescription -notmatch \'Tailscale|Virtual|VPN|Hyper-V\'} | Select-Object -First 1).LinkSpeed"]',
                    'lastvalue' => '100 Mbps',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-CAVO-VECCHIO');

        $this->assertSame('100 Mbps', $host['metrics']['network_speed']);
    }

    /**
     * Bug reale corretto il 18/09/2026: lo script "Velocità link
     * Ethernet" è stato aggiornato per leggere separatamente
     * $a.ReceiveLinkSpeed/$a.TransmitLinkSpeed invece del solo
     * $a.LinkSpeed, restituendo "1000/1000 Mbps" - il vecchio parser si
     * aspettava un solo numero e sarebbe tornato null per tutti (capacità
     * "non rilevata" pur avendo il dato). Se mai risultassero asimmetrici,
     * vince il più basso (il vero collo di bottiglia), non una media.
     */
    public function test_powershell_link_speed_item_parses_the_receive_transmit_format(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-RX-TX', 'name' => 'PC-RX-TX', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-RX-TX'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'system.run[get-netadapter linkspeed]', 'lastvalue' => '100/100 Mbps'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-RX-TX');

        $this->assertSame('100 Mbps', $host['metrics']['network_speed']);
    }

    /**
     * Se ricezione e trasmissione risultassero asimmetrici, deve vincere
     * il più basso (il vero collo di bottiglia del collegamento).
     */
    public function test_powershell_link_speed_item_uses_the_lower_of_asymmetric_receive_transmit_values(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-ASIMMETRICO', 'name' => 'PC-ASIMMETRICO', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-ASIMMETRICO'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'system.run[get-netadapter linkspeed]', 'lastvalue' => '1000/100 Mbps'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-ASIMMETRICO');

        $this->assertSame('100 Mbps', $host['metrics']['network_speed']);
    }

    public function test_zabbix_metrics_keep_link_speed_and_adapter_max_speed_separate(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-CAVO-VECCHIO', 'name' => 'PC-CAVO-VECCHIO', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-CAVO-VECCHIO'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'system.run[get-netadapter linkspeed]', 'lastvalue' => '100 Mbps'],
                ['name' => 'Velocità massima scheda Ethernet', 'key_' => 'vfs.file.contents["C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt"]', 'lastvalue' => '1 Gbps'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-CAVO-VECCHIO');

        $this->assertSame('100 Mbps', $host['metrics']['network_link_speed']);
        $this->assertSame('1,0 Gbps', $host['metrics']['network_adapter_max_speed']);
    }

    public function test_zabbix_metrics_parse_numeric_adapter_max_speed_as_mbps(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-CAVO-VECCHIO', 'name' => 'PC-CAVO-VECCHIO', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-CAVO-VECCHIO'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'system.run[get-netadapter linkspeed]', 'lastvalue' => '100 Mbps'],
                ['name' => 'Velocità massima scheda Ethernet', 'key_' => 'system.run[get-ciminstance networkadapter speed]', 'lastvalue' => '1000'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-CAVO-VECCHIO');

        $this->assertSame('100 Mbps', $host['metrics']['network_link_speed']);
        $this->assertSame('1,0 Gbps', $host['metrics']['network_adapter_max_speed']);
    }

    public function test_zabbix_metrics_are_matched_by_the_new_template_item_names(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-PROVA10', 'name' => 'PC-PROVA10', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-PROVA10'],
                ['name' => 'Aggiornamenti Windows in sospeso', 'key_' => 'zeniith.windows.updates.pending', 'lastvalue' => '[{"Title":"Security Update","Severity":"Critical","KB":"5040001"}]'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'zeniith.network.link.speed', 'lastvalue' => '100 Mbps'],
                ['name' => 'Velocità massima scheda Ethernet', 'key_' => 'vfs.file.contents["C:\ProgramData\ZeniithTools\network-adapter-max-speed.txt"]', 'lastvalue' => '1,0 Gbps'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-PROVA10');

        $this->assertSame('100 Mbps', $host['metrics']['network_link_speed']);
        $this->assertSame('1,0 Gbps', $host['metrics']['network_adapter_max_speed']);
        $this->assertSame('Security Update', $host['metrics']['windows_updates_pending'][0]['title']);
    }

    /**
     * Lo script PowerShell ora rileva anche lui se la scheda trovata è
     * WiFi e aggiunge "(WiFi)" al valore (richiesto esplicitamente,
     * 17/09/2026) - va riconosciuto come flag SENZA rompere il parsing
     * del numero (es. su NOTEBOOK-PROVA1, caso reale: "270 Mbps (WiFi)").
     */
    public function test_network_speed_item_detects_wifi_marker_without_breaking_the_number(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'NOTEBOOK-PROVA1', 'name' => 'NOTEBOOK-PROVA1', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'NOTEBOOK-PROVA1'],
                [
                    'name' => 'Velocità link Ethernet',
                    'key_' => 'system.run[get-netadapter linkspeed]',
                    'lastvalue' => '270 Mbps (WiFi)',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'NOTEBOOK-PROVA1');

        $this->assertSame('270 Mbps', $host['metrics']['network_link_speed']);
        $this->assertTrue($host['metrics']['network_is_wifi']);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "se legge wifi e prende
     * quella del wifi (scrive wifi)... se ce la scritta (wifi) allora
     * nella casella non mettiamo la velocita ma scriviamo solo WiFi") -
     * lo script PowerShell ora scrive la stringa letterale "WiFi" (senza
     * numero) quando la scheda attiva è wireless, invece di accodare
     * "(WiFi)" a un numero come nella versione precedente.
     */
    public function test_network_speed_item_reads_the_literal_wifi_value_with_no_number(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'NOTEBOOK-PROVA1', 'name' => 'NOTEBOOK-PROVA1', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'NOTEBOOK-PROVA1'],
                [
                    'name' => 'Velocità link Ethernet',
                    'key_' => 'system.run[get-netadapter linkspeed]',
                    'lastvalue' => 'WiFi',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'NOTEBOOK-PROVA1');

        $this->assertTrue($host['metrics']['network_is_wifi']);
        $this->assertNull($host['metrics']['network_link_speed']);
    }

    public function test_network_speed_item_without_the_wifi_marker_is_not_flagged_as_wifi(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-PROVA10', 'name' => 'PC-PROVA10', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-PROVA10'],
                ['name' => 'Velocità link Ethernet', 'key_' => 'system.run[get-netadapter linkspeed]', 'lastvalue' => '1 Gbps'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-PROVA10');

        $this->assertFalse($host['metrics']['network_is_wifi']);
    }

    /**
     * Item "Aggiornamenti Windows in sospeso" (system.run[], richiesto
     * esplicitamente, 17/09/2026): `[]` (nessun aggiornamento) è un
     * valore vero e va distinto da "dato mai arrivato" (null) - mai
     * confonderli.
     */
    public function test_windows_updates_pending_item_is_parsed_from_json(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'DESKTOP-PROVA07', 'name' => 'DESKTOP-PROVA07', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-PROVA07'],
                [
                    'name' => 'Aggiornamenti Windows in sospeso',
                    'key_' => 'system.run[powershell.exe -NoProfile -Command "$s=New-Object -ComObject Microsoft.Update.Session;..."]',
                    'lastvalue' => '[{"Title":"Aggiornamento cumulativo KB5040001","Severity":"Critical","KB":"5040001"},{"Title":"Driver Update","Severity":"","KB":""}]',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-PROVA07');

        $pending = $host['metrics']['windows_updates_pending'];
        $this->assertCount(2, $pending);
        $this->assertSame('Aggiornamento cumulativo KB5040001', $pending[0]['title']);
        $this->assertSame('Critical', $pending[0]['severity']);
        $this->assertSame('5040001', $pending[0]['kb']);
        $this->assertNull($pending[1]['severity']);
    }

    /**
     * Bug reale corretto il 18/09/2026 (caso reale: "prima usciva [il
     * KB]" - il campo non era mai stato assente per davvero, la vera API
     * Windows Update lo restituisce come "KBArticleIds", un ARRAY di
     * stringhe, non "KB"/"KBArticleID" come cercava il parsing prima; la
     * gravità reale è "MsrcSeverity", non "Severity").
     */
    public function test_windows_updates_pending_item_reads_the_real_windows_update_field_names(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'DESKTOP-PROVA07', 'name' => 'DESKTOP-PROVA07', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-PROVA07'],
                [
                    'name' => 'Aggiornamenti Windows in sospeso',
                    'key_' => 'system.run[powershell.exe -NoProfile -Command "$s=New-Object -ComObject Microsoft.Update.Session;..."]',
                    'lastvalue' => '[{"Title":"Aggiornamento dell\'intelligence sulla sicurezza per Microsoft Defender Antivirus -2267602 KB","MsrcSeverity":null,"KBArticleIds":["2267602"]},{"Title":"HP Inc. - Firmware - Driver Update (2.33.0.0)","MsrcSeverity":null,"KBArticleIds":[]}]',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-PROVA07');

        $pending = $host['metrics']['windows_updates_pending'];
        $this->assertCount(2, $pending);
        $this->assertSame('2267602', $pending[0]['kb']);
        $this->assertNull($pending[0]['severity']);
        $this->assertNull($pending[1]['kb']);
    }

    /**
     * Bug reale corretto il 18/09/2026 (caso reale, "leggi beneeee" - il
     * numero KB era scritto nel titolo stesso: "Aggiornamento per
     * Microsoft Defender Antivirus... - 4052623 KB (versione...)" -
     * mentre "KBArticleIds" restituiva un array VUOTO per lo stesso
     * aggiornamento) - se il campo dedicato non c'è, il numero va
     * estratto dal titolo invece di essere perso.
     */
    public function test_windows_updates_pending_item_extracts_the_kb_from_the_title_when_the_field_is_empty(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'DESKTOP-PROVA06', 'name' => 'DESKTOP-PROVA06', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-PROVA06'],
                [
                    'name' => 'Aggiornamenti Windows in sospeso',
                    'key_' => 'system.run[powershell.exe -NoProfile -Command "$s=New-Object -ComObject Microsoft.Update.Session;..."]',
                    'lastvalue' => '[{"Title":"Aggiornamento per Microsoft Defender Antivirus piattaforma antimalware - 4052623 KB (versione 4.18.26080.4) - Canale corrente (Generico)","MsrcSeverity":null,"KBArticleIds":[]},{"Title":"Intel - Net - 7/12/2017 12:00:00 AM - 12.15.25.6712","MsrcSeverity":null,"KBArticleIds":[]}]',
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-PROVA06');

        $pending = $host['metrics']['windows_updates_pending'];
        // Il numero KB estratto dal titolo, anche con l'array vuoto.
        $this->assertSame('4052623', $pending[0]['kb']);
        // Un driver senza alcun numero KB nel titolo resta null per
        // davvero - non va inventato un numero che non c'è.
        $this->assertNull($pending[1]['kb']);
    }

    public function test_windows_updates_pending_item_with_an_empty_array_means_no_updates_not_missing_data(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'PC-AGGIORNATO', 'name' => 'PC-AGGIORNATO', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'PC-AGGIORNATO'],
                ['name' => 'Aggiornamenti Windows in sospeso', 'key_' => 'system.run[get microsoft.update.session]', 'lastvalue' => '[]'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'PC-AGGIORNATO');

        $this->assertSame([], $host['metrics']['windows_updates_pending']);
    }

    public function test_windows_updates_pending_item_with_empty_lastvalue_means_no_updates_not_missing_data(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'WIN-SERVER01', 'name' => 'WIN-SERVER01', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.10']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Host name of Zabbix agent running', 'key_' => 'system.hostname', 'lastvalue' => 'WIN-SERVER01'],
                ['name' => 'Aggiornamenti Windows in sospeso', 'key_' => 'system.run[get microsoft.update.session]', 'lastvalue' => ''],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'WIN-SERVER01');

        $this->assertSame([], $host['metrics']['windows_updates_pending']);
    }

    public function test_find_host_for_machine_returns_null_when_zabbix_is_unreachable(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $host = $this->service()->findHostForMachine($site, 'WIN-SERVER02');

        $this->assertNull($host);
    }

    public function test_find_host_for_machine_reads_the_newer_zabbix_agent_2_template_keys(): void
    {
        // Il template "Windows by Zabbix agent 2 active" (usato da alcune
        // installazioni) espone chiavi diverse dal template "classic" già
        // coperto sopra: percentuali già pronte (vm.memory.util,
        // system.cpu.util senza parametri), vfs.fs.dependent.size[C:,...]
        // e il conteggio core via wmi.get invece di system.cpu.num. Se
        // pfree arriva temporaneamente a 0 ma free/total sono validi,
        // ricalcoliamo la percentuale per non mostrare "0,0% (GB liberi)".
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '10711', 'host' => 'DESKTOP-RECEPTION', 'name' => 'DESKTOP-RECEPTION', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.50']], 'groups' => [['name' => 'De Prova s.r.l.']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['key_' => 'vm.memory.size[total]', 'lastvalue' => '17179869184'],
                ['key_' => 'vm.memory.util', 'lastvalue' => '42.5'],
                ['key_' => 'system.cpu.util', 'lastvalue' => '13.2'],
                ['key_' => 'vfs.fs.dependent.size[C:,total]', 'lastvalue' => '256000000000'],
                ['key_' => 'vfs.fs.dependent.size[C:,free]', 'lastvalue' => '64000000000'],
                ['key_' => 'vfs.fs.dependent.size[C:,pfree]', 'lastvalue' => '0'],
                ['key_' => 'wmi.get[root/cimv2,"Select NumberOfLogicalProcessors from Win32_ComputerSystem"]', 'lastvalue' => '8'],
                ['key_' => 'system.sw.os', 'lastvalue' => 'Windows 11 Pro'],
                ['key_' => 'system.hostname', 'lastvalue' => 'DESKTOP-RECEPTION'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findHostForMachine($site, 'DESKTOP-RECEPTION');

        $this->assertNotNull($host);
        $metrics = $host['metrics'];
        $this->assertSame(42.5, $metrics['ram_used_percent']);
        $this->assertSame(13.2, $metrics['cpu_used_percent']);
        $this->assertSame(25.0, $metrics['disk_free_percent']);
        $this->assertSame(8.0, $metrics['cpu_cores']);
        $this->assertSame('Windows 11 Pro', $metrics['os']);
        $this->assertSame('DESKTOP-RECEPTION', $metrics['computer_name']);
    }

    public function test_find_all_hosts_in_group_flags_network_devices_by_interface_type(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                // Interfaccia tipo 1 = Agente Zabbix: è un PC Windows vero.
                ['hostid' => '101', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO', 'status' => '0', 'interfaces' => [['ip' => '192.168.1.50', 'type' => '1']], 'groups' => []],
                // Interfaccia tipo 2 = SNMP: switch/AP/firewall, non un PC.
                ['hostid' => '102', 'host' => 'Switch PoE UBNT', 'name' => 'Switch PoE UBNT', 'status' => '0', 'interfaces' => [['ip' => '192.168.1.2', 'type' => '2']], 'groups' => []],
                // Nessuna interfaccia: non possiamo saperlo, non lo marchiamo apparato di rete.
                ['hostid' => '103', 'host' => 'PC-SENZA-INTERFACCE', 'name' => 'PC-SENZA-INTERFACCE', 'status' => '0', 'interfaces' => [], 'groups' => []],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $hosts = collect($this->service()->findAllHostsInGroup($site))->keyBy('hostid');

        $this->assertFalse($hosts['101']['is_network_device']);
        $this->assertTrue($hosts['102']['is_network_device']);
        $this->assertFalse($hosts['103']['is_network_device']);
    }

    public function test_find_all_hosts_reads_firmware_and_compares_it_with_the_latest_version(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Rete cliente',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '201', 'host' => 'SW-CORE', 'name' => 'Switch core', 'status' => '0',
                'interfaces' => [['ip' => '192.168.1.2', 'type' => '2']], 'groups' => [], 'inventory' => [],
                'macros' => [['macro' => '{$FIRMWARE.LATEST}', 'value' => '1.5.0']],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Firmware current version', 'key_' => 'device.firmware.current', 'lastvalue' => '1.2.0'],
                ['name' => 'Firmware latest available', 'key_' => 'device.firmware.latest', 'lastvalue' => '1.4.0'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $host = $this->service()->findAllHostsInGroup($site)[0];

        $this->assertSame('1.2.0', $host['metrics']['firmware_current']);
        $this->assertSame('1.5.0', $host['metrics']['firmware_latest']);
        $this->assertSame('update_available', $host['metrics']['firmware_update_status']);
    }

    public function test_find_active_problems_keeps_host_context_without_select_hosts(): void
    {
        $site = CustomerSite::factory()->create(['zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php']);
        Http::fake(fn () => Http::response([
            'jsonrpc' => '2.0',
            'result' => [['name' => 'Servizio non attivo', 'clock' => 1746701200]],
            'id' => 1,
        ]));

        $problems = $this->service()->findActiveProblems($site, '101');

        $this->assertCount(1, $problems);
        $this->assertSame('Servizio non attivo', $problems[0]['name']);
        $this->assertSame('101', $problems[0]['hosts'][0]['hostid']);
        Http::assertSent(fn ($request): bool => ! str_contains($request->body(), 'selectHosts'));
    }

    public function test_find_active_problems_for_group_uses_hostids_without_select_hosts(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101'],
                ['hostid' => '102'],
            ], 'id' => 1]),
            str_contains($request->body(), '"hostids":["101"]') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['name' => 'Agente non disponibile', 'clock' => 1746701200],
            ], 'id' => 1]),
            str_contains($request->body(), '"hostids":["102"]') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $problems = $this->service()->findActiveProblemsForGroup($site);

        $this->assertCount(1, $problems);
        $this->assertSame('101', $problems[0]['hosts'][0]['hostid']);
        Http::assertSent(fn ($request): bool => ! str_contains($request->body(), 'selectHosts'));
    }

    public function test_find_activity_hours_computes_downtime_intervals_from_agent_availability_events(): void
    {
        $this->travelTo('2026-10-05 12:00:00');
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '5001', 'hosts' => [['hostid' => '101']]],
            ], 'id' => 1]),
            // Due cicli: 1h di downtime il 10/09, 10h il 15-16/09 (a
            // cavallo di mezzanotte) - 11h di downtime totali nel mese.
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['clock' => (string) Carbon::parse('2026-09-10 08:00:00')->timestamp, 'value' => '1', 'objectid' => '5001'],
                ['clock' => (string) Carbon::parse('2026-09-10 09:00:00')->timestamp, 'value' => '0', 'objectid' => '5001'],
                ['clock' => (string) Carbon::parse('2026-09-15 20:00:00')->timestamp, 'value' => '1', 'objectid' => '5001'],
                ['clock' => (string) Carbon::parse('2026-09-16 06:00:00')->timestamp, 'value' => '0', 'objectid' => '5001'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findActivityHoursForGroup(
            $site,
            Carbon::parse('2026-09-01 00:00:00'),
            Carbon::parse('2026-09-30 23:59:59'),
        );

        $this->assertArrayHasKey('101', $result);
        $this->assertSame(2, $result['101']['cycles']);
        $this->assertFalse($result['101']['anomalous']);
        $this->assertSame(30, $result['101']['days']);
        // 30 giorni = 720h, meno 11h di downtime = 709h.
        $this->assertEqualsWithDelta(709.0, $result['101']['hours'], 1.0);
        // Ogni singolo periodo di inattività (non solo il totale), più
        // recente prima - per il report "il giorno X alle ore Y il PC è
        // stato inattivo per Z minuti".
        $this->assertCount(2, $result['101']['intervals']);
        $this->assertSame('2026-09-15T20:00:00+00:00', $result['101']['intervals'][0]['started_at']);
        $this->assertSame(600, $result['101']['intervals'][0]['minutes']);
        $this->assertSame('2026-09-10T08:00:00+00:00', $result['101']['intervals'][1]['started_at']);
        $this->assertSame(60, $result['101']['intervals'][1]['minutes']);
        // Totale preciso (per la colonna "Inattività" del report), non la
        // somma dei soli intervalli mostrati sopra: 600 + 60 = 660 minuti.
        $this->assertSame(660, $result['101']['downtime_minutes']);
    }

    public function test_find_activity_hours_flags_too_many_shutdowns_as_anomalous(): void
    {
        $this->travelTo('2026-09-06 12:00:00');
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        // 10 cicli spegnimento/accensione in 2 giorni (1-2 settembre) - ben
        // oltre la soglia di 2/giorno in media.
        $events = [];
        $start = Carbon::parse('2026-09-01 00:00:00');
        for ($i = 0; $i < 10; $i++) {
            $problemAt = $start->clone()->addHours($i * 4);
            $events[] = ['clock' => (string) $problemAt->timestamp, 'value' => '1', 'objectid' => '5001'];
            $events[] = ['clock' => (string) $problemAt->clone()->addMinutes(10)->timestamp, 'value' => '0', 'objectid' => '5001'];
        }

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '5001', 'hosts' => [['hostid' => '101']]],
            ], 'id' => 1]),
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => $events, 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findActivityHoursForGroup(
            $site,
            Carbon::parse('2026-09-01 00:00:00'),
            Carbon::parse('2026-09-02 23:59:59'),
        );

        $this->assertSame(10, $result['101']['cycles']);
        $this->assertTrue($result['101']['anomalous']);
    }

    public function test_find_activity_hours_returns_empty_when_zabbix_is_not_configured(): void
    {
        $site = CustomerSite::factory()->create(['zabbix_url' => null, 'zabbix_host_group' => null]);

        $result = $this->service()->findActivityHoursForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

        $this->assertSame([], $result);
        Http::assertNothingSent();
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "facciamo il fattore media
     * cpu e ram però che la prende Zabbix, non noi") - i trend che Zabbix
     * conserva per gli item numerici (una riga per ora, avg/num), non i
     * campioni grezzi ricalcolati a mano. Media pesata per numero di
     * campioni per ogni item, poi per host.
     */
    public function test_find_average_cpu_ram_reads_zabbix_trends_not_raw_history(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '501', 'hostid' => '101', 'key_' => 'system.cpu.util'],
                ['itemid' => '502', 'hostid' => '101', 'key_' => 'vm.memory.util'],
            ], 'id' => 1]),
            str_contains($request->body(), '"trend.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                // CPU: 2 ore, 20% con 60 campioni e 40% con 30 campioni -> media pesata (20*60+40*30)/90 = 26,67 -> 26,7
                ['itemid' => '501', 'value_avg' => '20', 'num' => '60'],
                ['itemid' => '501', 'value_avg' => '40', 'num' => '30'],
                // RAM: un'unica ora al 55%.
                ['itemid' => '502', 'value_avg' => '55', 'num' => '10'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findAverageCpuRamForGroup(
            $site,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(26.7, $result['101']['cpu_used_percent']);
        $this->assertSame(55.0, $result['101']['ram_used_percent']);
    }

    /**
     * Quando il template espone solo la CPU come "idle" (system.cpu.util[,idle]),
     * la media va invertita (100 - idle), come già per l'ultimo valore.
     */
    public function test_find_average_cpu_ram_inverts_idle_based_cpu_items(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '501', 'hostid' => '101', 'key_' => 'system.cpu.util[,idle]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"trend.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '501', 'value_avg' => '75', 'num' => '10'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findAverageCpuRamForGroup(
            $site,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        // 75% idle -> 25% usato, non 75%.
        $this->assertSame(25.0, $result['101']['cpu_used_percent']);
    }

    public function test_find_windows_system_events_for_group_reads_eventlog_history(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'PC-01', 'name' => 'PC-01'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[System,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-16 08:00:00')->timestamp, 'logeventid' => '6008', 'source' => 'EventLog'],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-16 09:00:00')->timestamp, 'logeventid' => '1001', 'source' => 'Microsoft-Windows-WER-SystemErrorReporting'],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-16 10:00:00')->timestamp, 'logeventid' => '1001', 'source' => 'BugCheck'],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-16 11:00:00')->timestamp, 'logeventid' => '41', 'source' => 'Microsoft-Windows-Kernel-Power'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSystemEventsForGroup(
            $site,
            Carbon::parse('2026-09-16'),
            Carbon::parse('2026-09-16'),
        );

        $this->assertCount(3, $events);
        $this->assertSame('unexpected_shutdown', $events[0]['Type']);
        $this->assertSame('bsod_crash', $events[1]['Type']);
        $this->assertSame('PC-01', $events[1]['Computer']);
        $this->assertSame('unexpected_shutdown', $events[2]['Type']);
    }

    /**
     * Bug reale corretto il 18/09/2026 (cliente "De Prova", host PC-PROVA10):
     * una history.get di un mese intero su un host rumoroso (centinaia
     * di eventi Security automatici al giorno, testo completo per
     * ognuno) faceva esaurire la memoria del frontend Zabbix (HTTP 500 a
     * corpo vuoto, riprodotto con curl diretto). Ora viene spezzata per
     * GIORNO (non a settimana, insufficiente) - qui si verifica che un
     * periodo di 3 giorni generi esattamente 3 chiamate history.get, non
     * un loop infinito né duplicati.
     */
    public function test_find_windows_system_events_splits_a_period_into_daily_history_get_calls(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        $historyCalls = 0;

        Http::fake(function ($request) use (&$historyCalls) {
            if (str_contains($request->body(), '"hostgroup.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]);
            }
            if (str_contains($request->body(), '"host.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [
                    ['hostid' => '101', 'host' => 'PC-01', 'name' => 'PC-01'],
                ], 'id' => 1]);
            }
            if (str_contains($request->body(), '"item.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [
                    ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[System,,,,skip]'],
                ], 'id' => 1]);
            }
            if (str_contains($request->body(), '"history.get"')) {
                $historyCalls++;

                return Http::response(['jsonrpc' => '2.0', 'result' => [
                    ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-01 08:00:00')->addDays($historyCalls - 1)->timestamp, 'logeventid' => '6005', 'source' => 'EventLog'],
                ], 'id' => 1]);
            }

            return Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]);
        });

        $events = $this->service()->findWindowsSystemEventsForGroup(
            $site,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-03'),
        );

        $this->assertSame(3, $historyCalls);
        $this->assertCount(3, $events);
    }

    /**
     * Bug reale corretto il 18/09/2026: un cliente con molti PC continuava
     * a dare "history.get status=500" (risposta vuota, crash del
     * frontend Zabbix) anche con il chunking giornaliero, perché un solo
     * host "rumoroso" restava mescolato nella stessa richiesta di TUTTI
     * gli altri host del gruppo. Ogni host deve finire in una richiesta
     * SEPARATA (oltre al chunking per giorno), così uno rumoroso non
     * trascina giù anche gli altri.
     */
    public function test_find_windows_system_events_queries_each_host_in_a_separate_history_get_call(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        $historyItemIds = [];

        Http::fake(function ($request) use (&$historyItemIds) {
            if (str_contains($request->body(), '"hostgroup.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]);
            }
            if (str_contains($request->body(), '"host.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [
                    ['hostid' => '101', 'host' => 'PC-RUMOROSO', 'name' => 'PC-RUMOROSO'],
                    ['hostid' => '102', 'host' => 'PC-TRANQUILLO', 'name' => 'PC-TRANQUILLO'],
                ], 'id' => 1]);
            }
            if (str_contains($request->body(), '"item.get"')) {
                return Http::response(['jsonrpc' => '2.0', 'result' => [
                    ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[System,,,,skip]'],
                    ['itemid' => '9002', 'hostid' => '102', 'key_' => 'eventlog[System,,,,skip]'],
                ], 'id' => 1]);
            }
            if (str_contains($request->body(), '"history.get"')) {
                $body = json_decode($request->body(), true);
                $historyItemIds[] = $body['params']['itemids'];

                return Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]);
            }

            return Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]);
        });

        $this->service()->findWindowsSystemEventsForGroup(
            $site,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-01'),
        );

        // Un solo giorno, due host: 2 chiamate history.get, mai un item
        // dell'uno mescolato con quello dell'altro nella stessa richiesta.
        $this->assertCount(2, $historyItemIds);
        foreach ($historyItemIds as $itemIds) {
            $this->assertCount(1, $itemIds);
        }
        $this->assertEqualsCanonicalizing(['9001', '9002'], array_merge(...$historyItemIds));
    }

    public function test_find_windows_session_events_for_group_reads_security_and_zeniith_marker_events(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'PC-01', 'name' => 'PC-01'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[Security,,,,skip]'],
                ['itemid' => '9002', 'hostid' => '101', 'key_' => 'eventlog[Application,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-17 08:00:00')->timestamp, 'logeventid' => '4801', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Account Name:\tmario"],
                ['itemid' => '9002', 'clock' => (string) Carbon::parse('2026-09-17 17:00:00')->timestamp, 'logeventid' => '999', 'source' => 'ZeniithGPO', 'value' => 'Logoff forzato per inattivita: utente mario, PC PC-01'],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-17 17:00:03')->timestamp, 'logeventid' => '4647', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Account Name:\tmario"],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-17'),
            Carbon::parse('2026-09-17'),
        );

        $this->assertSame(['unlock', 'forced_logoff_marker', 'logout'], array_column($events, 'Type'));
        $this->assertSame('mario', $events[0]['User']);
        $this->assertSame('application', $events[1]['Channel']);
    }

    /**
     * Bug reale trovato il 23/09/2026 su luca.neri: i metadati generici
     * di un evento creato con eventcreate.exe (marker 999) riportano "Nome
     * utente:" gia' come "DOMINIO\utente", a differenza dei campi separati
     * di 4624/4634. Se non viene normalizzato, il marker forzato non
     * combacia piu' con lo User (senza dominio) del login/unlock nello
     * stesso pairing e il logout forzato reale sparisce dal conteggio.
     */
    public function test_windows_event_user_strips_the_domain_prefix_from_the_marker_metadata(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'NICOLA', 'name' => 'luca.neri'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9002', 'hostid' => '101', 'key_' => 'eventlog[Application,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9002', 'clock' => (string) Carbon::parse('2026-09-22 17:25:02')->timestamp, 'logeventid' => '999', 'source' => 'ZeniithGPO', 'value' => "Nome utente:\tDEPROVA\\luca.neri\r\nLogoff forzato per inattivita: utente luca.neri, dominio DEPROVA, PC NICOLA, inattivo da 900 secondi"],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-22'),
            Carbon::parse('2026-09-22'),
        );

        $this->assertCount(1, $events);
        $this->assertSame('forced_logoff_marker', $events[0]['Type']);
        $this->assertSame('luca.neri', $events[0]['User']);
    }

    public function test_find_windows_session_events_for_group_ignores_service_logon_events(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'DESKTOP-PROVA02', 'name' => 'DESKTOP-PROVA02'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[Security,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                [
                    'itemid' => '9001',
                    'clock' => (string) Carbon::parse('2026-09-18 00:07:00')->timestamp,
                    'logeventid' => '4624',
                    'source' => 'Microsoft-Windows-Security-Auditing',
                    'value' => "Account Name:\tSYSTEM\r\nLogon Type:\t5\r\nProcess Name:\tC:\\Windows\\System32\\services.exe",
                ],
                [
                    'itemid' => '9001',
                    'clock' => (string) Carbon::parse('2026-09-18 08:15:00')->timestamp,
                    'logeventid' => '4624',
                    'source' => 'Microsoft-Windows-Security-Auditing',
                    'value' => "Account Name:\tmario\r\nLogon Type:\t2",
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-18'),
            Carbon::parse('2026-09-18'),
        );

        $this->assertCount(1, $events);
        $this->assertSame('login', $events[0]['Type']);
        // 08:15 UTC = 10:15 ora italiana (CEST, UTC+2 a settembre) - il
        // 'Time' restituito e' gia' nell'offset locale (bug reale,
        // 22/09/2026: il report mostrava l'orario UTC grezzo).
        $this->assertSame('10:15', Carbon::parse($events[0]['Time'])->format('H:i'));
        $this->assertSame('mario', $events[0]['User']);
    }

    public function test_find_windows_session_events_for_group_accepts_only_real_console_user_logons(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'DESKTOP-PROVA02', 'name' => 'DESKTOP-PROVA02'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[Security,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-18 07:00:00')->timestamp, 'logeventid' => '4624', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Account Name:\tmario\r\nLogon Type:\t7"],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-18 07:30:00')->timestamp, 'logeventid' => '4624', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Account Name:\tmario\r\nLogon Type:\t10"],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-18 08:00:00')->timestamp, 'logeventid' => '4624', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Subject:\r\n\tAccount Name:\tSYSTEM\r\n\tLogon ID:\t0x3e7\r\nNew Logon:\r\n\tAccount Name:\tpaolo.blu\r\n\tLogon ID:\t0xabc123\r\nLogon Type:\t2"],
                ['itemid' => '9001', 'clock' => (string) Carbon::parse('2026-09-18 08:30:00')->timestamp, 'logeventid' => '4624', 'source' => 'Microsoft-Windows-Security-Auditing', 'value' => "Account Name:\tSYSTEM\r\nLogon Type:\t5"],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-18'),
            Carbon::parse('2026-09-18'),
        );

        $this->assertCount(1, $events);
        $this->assertSame('login', $events[0]['Type']);
        // 08:00 UTC = 10:00 ora italiana (CEST) - vedi commento nel test
        // precedente per il motivo.
        $this->assertSame('10:00', Carbon::parse($events[0]['Time'])->format('H:i'));
        $this->assertSame('paolo.blu', $events[0]['User']);
        $this->assertSame('0xabc123', $events[0]['LogonId']);
    }

    /**
     * Bug reale (22/09/2026): "GUID accesso:" contiene "ID accesso:" come
     * sottostringa ("GU" + "ID accesso:"), quindi il regex del LogonId
     * intercettava per errore anche il GUID della sezione "Nuovo accesso" -
     * un evento 4624 (che ha sempre quella riga) finiva con un LogonId
     * sbagliato (il GUID, mai uguale a quello del 4647 corrispondente),
     * rompendo l'abbinamento login/logout per quella sessione.
     */
    public function test_find_windows_session_events_for_group_ignores_the_guid_line_when_extracting_the_logon_id(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '101', 'host' => 'PC-PROVA10', 'name' => 'PC-PROVA10'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '9001', 'hostid' => '101', 'key_' => 'eventlog[Security,,,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                [
                    'itemid' => '9001',
                    'clock' => (string) Carbon::parse('2026-09-22 08:00:00')->timestamp,
                    'logeventid' => '4624',
                    'source' => 'Microsoft-Windows-Security-Auditing',
                    'value' => "Soggetto:\r\n\tID sicurezza:\t\tNT AUTHORITY\\SYSTEM\r\n\tNome account:\t\tPC-PROVA10$\r\n\tID accesso:\t\t0x3e7\r\nInformazioni di accesso:\r\n\tTipo di accesso:\t\t2\r\nNuovo accesso:\r\n\tNome account:\t\tutente.prova\r\n\tID accesso:\t\t0x11fcb38a\r\n\tGUID accesso:\t\t{bdb7e108-bc74-b326-3e96-bf333d167ebf}",
                ],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-22'),
            Carbon::parse('2026-09-22'),
        );

        $this->assertCount(1, $events);
        $this->assertSame('utente.prova', $events[0]['User']);
        $this->assertSame('0x11fcb38a', $events[0]['LogonId']);
    }

    public function test_find_windows_session_events_for_group_falls_back_to_named_event_items(): void
    {
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['hostid' => '10715', 'host' => 'DESKTOP-PROVA05', 'name' => 'DESKTOP-PROVA03'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') && str_contains($request->body(), 'eventlog[') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            str_contains($request->body(), '"item.get"') && str_contains($request->body(), 'Zeniith GPO forced logout marker') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '64674', 'hostid' => '10715', 'name' => 'Zeniith GPO forced logout marker', 'key_' => 'eventlog[Application,,,,999,,skip]'],
            ], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            str_contains($request->body(), '"history.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['itemid' => '64674', 'clock' => (string) Carbon::parse('2026-09-17 17:00:00')->timestamp, 'logeventid' => '999', 'source' => 'ZeniithGPO', 'value' => 'Test marker Zeniith logout forzato'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $events = $this->service()->findWindowsSessionEventsForGroup(
            $site,
            Carbon::parse('2026-09-17'),
            Carbon::parse('2026-09-17'),
        );

        $this->assertCount(1, $events);
        $this->assertSame('DESKTOP-PROVA03', $events[0]['Computer']);
        $this->assertSame('forced_logoff_marker', $events[0]['Type']);
        $this->assertSame('application', $events[0]['Channel']);
    }

    public function test_find_idle_intervals_computes_real_inactivity_from_the_idle_trigger(): void
    {
        $this->travelTo('2026-10-05 12:00:00');
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '6001', 'hosts' => [['hostid' => '101', 'host' => 'PC-MARIO']]],
            ], 'id' => 1]),
            // Mouse/tastiera fermi da 5 minuti alle 10:00, di nuovo attivo
            // alle 10:45 - 45 minuti di inattività reale.
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['clock' => (string) Carbon::parse('2026-09-01 10:00:00')->timestamp, 'value' => '1', 'objectid' => '6001'],
                ['clock' => (string) Carbon::parse('2026-09-01 10:45:00')->timestamp, 'value' => '0', 'objectid' => '6001'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findIdleIntervalsForGroup(
            $site,
            Carbon::parse('2026-09-01 00:00:00'),
            Carbon::parse('2026-09-30 23:59:59'),
        );

        // Chiave = nome host Zabbix, non hostid: è così che le sessioni
        // Windows lo identificano (campo 'Computer'), niente da risolvere
        // con una seconda chiamata.
        $this->assertArrayHasKey('PC-MARIO', $result);
        $this->assertCount(1, $result['PC-MARIO']);
        $this->assertSame('2026-09-01T10:00:00+00:00', $result['PC-MARIO'][0]['started_at']);
        $this->assertSame(45, $result['PC-MARIO'][0]['minutes']);
    }

    public function test_find_idle_intervals_includes_a_host_with_zero_idle_time_in_the_period(): void
    {
        $this->travelTo('2026-10-05 12:00:00');
        $site = CustomerSite::factory()->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Prova s.r.l.',
        ]);

        // Il trigger è configurato per questo PC, ma non è mai scattato nel
        // periodo - va distinto da "il trigger non è nemmeno configurato"
        // (chiave del tutto assente dal risultato): qui il dato reale
        // "zero inattività" c'è, e va usato al posto della stima.
        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '22']], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '6001', 'hosts' => [['hostid' => '101', 'host' => 'PC-MARIO']]],
            ], 'id' => 1]),
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        $result = $this->service()->findIdleIntervalsForGroup(
            $site,
            Carbon::parse('2026-09-01 00:00:00'),
            Carbon::parse('2026-09-30 23:59:59'),
        );

        $this->assertArrayHasKey('PC-MARIO', $result);
        $this->assertSame([], $result['PC-MARIO']);
    }

    public function test_find_idle_intervals_returns_empty_when_zabbix_is_not_configured(): void
    {
        $site = CustomerSite::factory()->create(['zabbix_url' => null, 'zabbix_host_group' => null]);

        $result = $this->service()->findIdleIntervalsForGroup($site, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30'));

        $this->assertSame([], $result);
        Http::assertNothingSent();
    }
}
