<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Services\Network\NetworkProbeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkBrasManagementIp;
use Modules\IspProvisioning\Contracts\NasSessionReader;
use Modules\IspProvisioning\Contracts\NasTrafficReader;
use Modules\IspProvisioning\Contracts\PingRunner;
use Modules\IspProvisioning\Services\Network\RouterosTrafficReader;
use ReflectionMethod;
use Tests\TestCase;

class ServiceControlTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = User::factory()->create(['role' => 'user']);
        $this->operator->givePermissionTo('clients.view', 'services.control');

        // "radacct" sulla connessione di test, al posto del database FreeRADIUS reale.
        Schema::create('radacct', function ($table): void {
            $table->id();
            $table->string('username');
            $table->string('nasipaddress')->nullable();
            $table->string('framedipaddress')->nullable();
            $table->string('callingstationid')->nullable();
            $table->dateTime('acctstarttime')->nullable();
            $table->dateTime('acctupdatetime')->nullable();
            $table->dateTime('acctstoptime')->nullable();
            $table->integer('acctsessiontime')->nullable();
            $table->bigInteger('acctinputoctets')->nullable();
            $table->bigInteger('acctoutputoctets')->nullable();
            $table->string('acctterminatecause')->nullable();
        });
        config(['freeradius.enabled' => true, 'freeradius.connection' => DB::getDefaultConnection(), 'freeradius.timezone' => 'UTC']);
    }

    /** @return array{0: Customer, 1: SiteAssignment} */
    private function pppoeService(string $username = 'zn000123', ?string $staticIp = '198.18.100.5'): array
    {
        $site = CustomerSite::factory()->create();
        $service = SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'status' => 'active', 'label' => 'Fibra Napoli', 'service_plan_id' => ServicePlan::factory()->create()->id]);
        $ip = IpAssignment::factory()->create([
            'customer_site_id' => $site->id, 'site_assignment_id' => $service->id, 'connection_type' => 'pppoe', 'status' => 'active',
            'pppoe_username' => $username, 'pppoe_password' => 'x',
            'ip_address_id' => $staticIp ? IpAddress::factory()->create(['address' => $staticIp])->id : null,
        ]);
        $service->update(['ip_assignment_id' => $ip->id]);

        return [$site->customer, $service];
    }

    private function radacct(array $row): void
    {
        DB::table('radacct')->insert(['username' => 'zn000123', 'nasipaddress' => '10.0.0.1', 'framedipaddress' => '198.18.100.5', 'acctstarttime' => now()->subHours(3)->format('Y-m-d H:i:s'),
            'acctupdatetime' => now()->subMinutes(2)->format('Y-m-d H:i:s'), 'acctsessiontime' => 10800, 'acctinputoctets' => 1000, 'acctoutputoctets' => 5000, ...$row]);
    }

    public function test_an_open_session_means_online_with_ip_nas_and_duration(): void
    {
        [$customer, $service] = $this->pppoeService();
        $this->radacct([]);

        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $service]))
            ->assertOk()->assertJson(['ok' => true, 'status' => 'online', 'username' => 'zn000123', 'framed_ip' => '198.18.100.5', 'nas_ip' => '10.0.0.1', 'duration' => 10800, 'active_count' => 1]);
    }

    public function test_no_open_session_is_offline_and_a_stale_one_is_reported_as_uncertain(): void
    {
        [$customer, $service] = $this->pppoeService();
        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $service]))->assertJson(['status' => 'offline']);

        $this->radacct(['acctupdatetime' => now()->subHours(6)->format('Y-m-d H:i:s')]);
        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $service]))->assertJson(['status' => 'unknown']);
    }

    public function test_missing_username_or_disabled_freeradius_never_error_out(): void
    {
        [$customer, $service] = $this->pppoeService();
        $service->ipAssignment->update(['pppoe_username' => null]);
        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $service->fresh()]))->assertStatus(422)->assertJson(['status' => 'missing_username']);

        [$customer2, $service2] = $this->pppoeService('zn000999');
        config(['freeradius.enabled' => false]);
        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer2, $service2]))->assertOk()->assertJson(['ok' => false, 'status' => 'not_configured']);
    }

    public function test_a_freeradius_failure_is_reported_without_a_500(): void
    {
        [$customer, $service] = $this->pppoeService();
        // Un database a parte e vuoto: su PostgreSQL un errore sulla connessione
        // del test ne annullerebbe la transazione.
        config([
            'database.connections.radius_without_tables' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'freeradius.connection' => 'radius_without_tables',
        ]);

        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $service]))->assertOk()->assertJson(['ok' => false, 'status' => 'error']);
        $this->actingAs($this->operator)->getJson(route('clients.control.sessions', [$customer, $service]))->assertOk()->assertJson(['ok' => false, 'status' => 'error', 'rows' => []]);
    }

    public function test_the_month_sessions_have_totals_and_a_csv_export(): void
    {
        [$customer, $service] = $this->pppoeService();
        $this->radacct(['acctstoptime' => now()->format('Y-m-d H:i:s'), 'acctterminatecause' => 'User-Request', 'acctsessiontime' => 3600, 'acctinputoctets' => 100, 'acctoutputoctets' => 900]);
        $this->radacct(['acctstarttime' => now()->startOfMonth()->addMinute()->format('Y-m-d H:i:s'), 'acctstoptime' => now()->format('Y-m-d H:i:s'), 'acctsessiontime' => 60, 'acctinputoctets' => 10, 'acctoutputoctets' => 90]);
        $this->radacct(['acctstarttime' => now()->subMonths(2)->format('Y-m-d H:i:s'), 'acctstoptime' => now()->subMonths(2)->addHour()->format('Y-m-d H:i:s')]);
        $this->radacct(['username' => 'altro-utente']);

        $this->actingAs($this->operator)->getJson(route('clients.control.sessions', [$customer, $service]))->assertOk()
            ->assertJsonPath('totals.count', 2)->assertJsonPath('totals.download', 990)->assertJsonPath('totals.upload', 110)->assertJsonPath('totals.total', 1100)
            ->assertJsonPath('rows.0.terminate_cause', 'User-Request');

        $csv = $this->actingAs($this->operator)->get(route('clients.control.sessions.export', [$customer, $service]))->assertOk()->streamedContent();
        $this->assertStringContainsString('username,nas_ip,ip', $csv);
        $this->assertStringContainsString('zn000123,10.0.0.1,198.18.100.5', $csv);
        $this->assertStringNotContainsString('altro-utente', $csv);
    }

    public function test_ping_targets_the_live_session_ip_then_the_assigned_ip_and_reports_results(): void
    {
        $runner = new class implements PingRunner
        {
            public array $pinged = [];

            public array $result = ['ok' => true, 'latency_ms' => 4.2, 'packet_loss' => 0, 'raw' => 'ok', 'available' => true];

            public function ping(string $ip): array
            {
                $this->pinged[] = $ip;

                return $this->result;
            }
        };
        $this->app->instance(PingRunner::class, $runner);
        [$customer, $service] = $this->pppoeService('zn000123', '198.18.100.5');

        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $service]))->assertOk()->assertJson(['ok' => true, 'ip' => '198.18.100.5', 'latency_ms' => 4.2, 'packet_loss' => 0]);

        $this->radacct(['framedipaddress' => '100.64.7.7']);
        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $service]));
        $this->assertSame(['198.18.100.5', '100.64.7.7'], $runner->pinged);

        $runner->result = ['ok' => false, 'latency_ms' => null, 'packet_loss' => 100, 'raw' => 'lost', 'available' => true];
        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $service]))->assertOk()->assertJson(['ok' => false, 'packet_loss' => 100]);
        $runner->result = ['ok' => false, 'latency_ms' => null, 'packet_loss' => null, 'raw' => '', 'available' => false];
        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $service]))->assertJson(['status' => 'unavailable']);
    }

    public function test_ping_without_any_ip_is_refused(): void
    {
        [$customer, $service] = $this->pppoeService('zn000123', null);

        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $service]))->assertStatus(422)->assertJson(['status' => 'missing_ip']);
    }

    public function test_traffic_is_read_from_the_bras_that_holds_the_session(): void
    {
        $reader = new class implements NasTrafficReader
        {
            public array $call = [];

            public ?NetworkProbeException $failure = null;

            public function pppoeTraffic(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
            {
                $this->call = [$host, $port, $apiUser, $apiPassword, $tls, $pppoeUsername];
                if ($this->failure) {
                    throw $this->failure;
                }

                return ['interface' => "<pppoe-{$pppoeUsername}>", 'download_bps' => 25_000_000, 'upload_bps' => 4_000_000, 'download_pps' => 2100, 'upload_pps' => 900];
            }
        };
        $this->app->instance(NasTrafficReader::class, $reader);
        [$customer, $service] = $this->pppoeService();
        $url = route('clients.control.traffic', [$customer, $service]);

        // Nessuna sessione: niente da leggere.
        $this->actingAs($this->operator)->getJson($url)->assertJson(['ok' => false, 'status' => 'offline']);

        $this->radacct([]);
        $this->actingAs($this->operator)->getJson($url)->assertJson(['ok' => false, 'status' => 'nas_not_found']);

        $nas = NetworkAccessServer::factory()->create(['name' => 'BRAS-NA', 'management_ip' => null, 'api_username' => null]);
        NetworkBrasManagementIp::query()->create(['network_access_server_id' => $nas->id, 'management_ip' => '10.0.0.1', 'is_primary' => true]);
        $this->actingAs($this->operator)->getJson($url)->assertJson(['status' => 'nas_no_credentials']);

        $nas->update(['api_username' => 'api', 'api_password' => 'S3cret', 'api_ssl' => true]);
        $this->actingAs($this->operator)->getJson($url)->assertOk()
            ->assertJson(['ok' => true, 'nas' => 'BRAS-NA', 'download_bps' => 25_000_000, 'upload_bps' => 4_000_000, 'download_pps' => 2100, 'upload_pps' => 900]);
        $this->assertSame(['10.0.0.1', 8729, 'api', 'S3cret', true, 'zn000123'], $reader->call);

        $reader->failure = new NetworkProbeException('Sessione PPPoE zn000123 non trovata sul BRAS.');
        $this->actingAs($this->operator)->getJson($url)->assertOk()->assertJson(['ok' => false, 'status' => 'error'])->assertJsonPath('message', 'Sessione PPPoE zn000123 non trovata sul BRAS.');
    }

    public function test_routeros_traffic_is_parsed_with_download_and_upload_from_the_bras_point_of_view(): void
    {
        $reader = new RouterosTrafficReader;
        [$client, $server] = $this->socketPair();
        $sentence = fn (array $words) => implode('', array_map(fn (string $word) => (new ReflectionMethod($reader, 'encodeLength'))->invoke($reader, strlen($word)).$word, $words))."\x00";

        // rx = dal cliente (upload), tx = verso il cliente (download)
        fwrite($server, $sentence(['!re', '=name=<pppoe-zn000123>', '=rx-bits-per-second=4000000', '=tx-bits-per-second=25000000']).$sentence(['!done']));
        $rows = (new ReflectionMethod($reader, 'command'))->invoke($reader, $client, ['/interface/monitor-traffic', '=interface=<pppoe-zn000123>', '=once=']);
        $row = (new ReflectionMethod($reader, 'firstRow'))->invoke($reader, $rows);

        $this->assertSame('25000000', $row['tx-bits-per-second']);
        $this->assertSame('4000000', $row['rx-bits-per-second']);
    }

    public function test_the_page_lists_services_and_the_routes_are_protected(): void
    {
        [$customer, $service] = $this->pppoeService();
        $other = $this->pppoeService('zn000777');

        $this->actingAs($this->operator)->get(route('clients.control.index', $customer))->assertOk()
            ->assertSee('Controllo servizi')->assertSee('Fibra Napoli')->assertSee('zn000123')->assertSee('198.18.100.5')
            ->assertSee('Ping dal server')->assertSee('Traffico in tempo reale')->assertSee('Sessioni del mese');
        // Un servizio di un altro cliente non è raggiungibile da questo URL.
        $this->actingAs($this->operator)->getJson(route('clients.control.pppoe-status', [$customer, $other[1]]))->assertNotFound();
        $this->actingAs($this->operator)->postJson(route('clients.control.ping', [$customer, $other[1]]))->assertNotFound();

        $nobody = User::factory()->create(['role' => 'user']);
        $nobody->givePermissionTo('clients.view', 'services.view');
        foreach ([['get', route('clients.control.index', $customer)], ['get', route('clients.control.pppoe-status', [$customer, $service])], ['post', route('clients.control.ping', [$customer, $service])],
            ['get', route('clients.control.traffic', [$customer, $service])], ['get', route('clients.control.sessions.export', [$customer, $service])]] as [$method, $url]) {
            $this->actingAs($nobody)->{$method}($url)->assertForbidden();
        }
    }

    public function test_the_client_profile_links_to_the_control_page_only_with_permission(): void
    {
        [$customer] = $this->pppoeService();
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('clients.view');

        $this->actingAs($viewer)->get(route('clients.show', $customer))->assertOk()->assertDontSee('Controllo servizi');
        $this->actingAs($this->operator)->get(route('clients.show', $customer))->assertOk()->assertSee('Controllo servizi');
    }

    private function fakeSessionReader(): object
    {
        $reader = new class implements NasSessionReader
        {
            public array $session = ['name' => 'zn000123', 'address' => '100.64.7.7', 'caller_id' => 'AA:BB:CC:DD:EE:FF', 'uptime' => '3h2m1s', 'service' => 'pppoe'];

            public array $pinged = [];

            public ?NetworkProbeException $failure = null;

            public function pppoeSession(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
            {
                if ($this->failure) {
                    throw $this->failure;
                }

                return $this->session;
            }

            public function ping(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $ip, int $count = 4, float $timeout = 8.0): array
            {
                $this->pinged[] = [$host, $ip];

                return ['sent' => 4, 'received' => 4, 'packet_loss' => 0, 'min_ms' => 11.0, 'avg_ms' => 12.0, 'max_ms' => 13.0];
            }
        };
        $this->app->instance(NasSessionReader::class, $reader);
        $this->app->instance(NasTrafficReader::class, new class implements NasTrafficReader
        {
            public function pppoeTraffic(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
            {
                return ['interface' => "<pppoe-{$pppoeUsername}>", 'download_bps' => 25_000_000, 'upload_bps' => 4_000_000, 'download_pps' => 2100, 'upload_pps' => 900];
            }
        });

        return $reader;
    }

    public function test_the_technical_check_reads_session_ping_and_traffic_from_the_bras(): void
    {
        $reader = $this->fakeSessionReader();
        [$customer, $service] = $this->pppoeService();
        $this->radacct([]);
        $nas = NetworkAccessServer::factory()->create(['name' => 'BRAS-NA', 'management_ip' => '10.0.0.1', 'api_username' => 'api', 'api_password' => 'S3cret']);

        $this->actingAs($this->operator)->postJson(route('clients.control.check', [$customer, $service]))->assertOk()
            ->assertJsonPath('nas.name', 'BRAS-NA')
            ->assertJsonPath('pppoe.status', 'online')->assertJsonPath('pppoe.source', 'bras')->assertJsonPath('pppoe.caller_id', 'AA:BB:CC:DD:EE:FF')->assertJsonPath('pppoe.uptime', '3h2m1s')
            ->assertJsonPath('ping.source', 'bras')->assertJsonPath('ping.ok', true)->assertJsonPath('ping.avg_ms', 12)->assertJsonPath('ping.ip', '100.64.7.7')
            ->assertJsonPath('traffic.download_bps', 25_000_000)->assertJsonPath('traffic.download_pps', 2100)
            ->assertJsonPath('radius.status', 'online');
        $this->assertSame([['10.0.0.1', '100.64.7.7']], $reader->pinged);

        $reader->session = [];
        $this->actingAs($this->operator)->postJson(route('clients.control.check', [$customer, $service]))->assertOk()
            ->assertJsonPath('pppoe.status', 'offline')->assertJsonPath('traffic.status', 'offline');

        $reader->failure = new NetworkProbeException('Autenticazione rifiutata.');
        $this->actingAs($this->operator)->postJson(route('clients.control.check', [$customer, $service]))->assertOk()
            ->assertJsonPath('pppoe.status', 'error')->assertJsonPath('pppoe.message', 'Autenticazione rifiutata.');
        $this->assertNotNull($nas);
    }

    public function test_the_technical_check_falls_back_to_freeradius_and_server_ping_without_a_usable_bras(): void
    {
        $this->fakeSessionReader();
        $this->app->instance(PingRunner::class, new class implements PingRunner
        {
            public function ping(string $ip): array
            {
                return ['ok' => true, 'latency_ms' => 4.2, 'packet_loss' => 0, 'raw' => 'ok', 'available' => true];
            }
        });
        [$customer, $service] = $this->pppoeService();
        $this->radacct([]);

        $this->actingAs($this->operator)->postJson(route('clients.control.check', [$customer, $service]))->assertOk()
            ->assertJsonPath('pppoe.source', 'freeradius')->assertJsonPath('pppoe.status', 'online')
            ->assertJsonPath('pppoe.message', "Nessun BRAS registrato con l'IP di gestione 10.0.0.1.")
            ->assertJsonPath('ping.source', 'server')->assertJsonPath('ping.latency_ms', 4.2);
    }

    public function test_the_technical_check_needs_a_username_and_the_control_permission(): void
    {
        [$customer, $service] = $this->pppoeService();
        $service->ipAssignment->update(['pppoe_username' => null]);

        $this->actingAs($this->operator)->postJson(route('clients.control.check', [$customer, $service]))->assertStatus(422)->assertJson(['status' => 'missing_username']);

        $nobody = User::factory()->create(['role' => 'user']);
        $nobody->givePermissionTo('clients.view');
        $this->actingAs($nobody)->postJson(route('clients.control.check', [$customer, $service]))->assertForbidden();
    }

    public function test_the_services_list_groups_services_by_site_with_the_action_urls(): void
    {
        [$customer, $service] = $this->pppoeService();

        $this->actingAs($this->operator)->getJson(route('clients.control.services', $customer))->assertOk()
            ->assertJsonPath('customer.name', $customer->name)
            ->assertJsonPath('sites.0.services.0.id', $service->id)
            ->assertJsonPath('sites.0.services.0.username', 'zn000123')
            ->assertJsonPath('sites.0.services.0.ip', '198.18.100.5')
            ->assertJsonPath('sites.0.services.0.check_url', route('clients.control.check', [$customer, $service]));

        $nobody = User::factory()->create(['role' => 'user']);
        $nobody->givePermissionTo('clients.view');
        $this->actingAs($nobody)->getJson(route('clients.control.services', $customer))->assertForbidden();
    }

    public function test_zabbix_status_and_traffic_are_matched_by_the_pppoe_username_and_stale_values_are_not_online(): void
    {
        [$customer, $service] = $this->pppoeService();
        $url = route('clients.control.zabbix', [$customer, $service]);

        // Sede senza Zabbix: nessun errore, solo "non configurato".
        $this->actingAs($this->operator)->getJson($url)->assertOk()->assertJson(['is_configured' => false, 'status' => 'not_configured']);

        $service->site->update(['zabbix_url' => 'https://zabbix.test/api_jsonrpc.php', 'zabbix_auth_token' => 'tok', 'zabbix_host_group' => 'Clienti']);
        $items = [
            ['name' => 'PPPoE status zn000123', 'key_' => 'pppoe.status[zn000123]', 'lastvalue' => '1', 'lastclock' => (string) now()->timestamp, 'units' => ''],
            ['name' => 'Traffico in zn000123', 'key_' => 'net.if.in[<pppoe-zn000123>]', 'lastvalue' => '25000000', 'lastclock' => (string) now()->timestamp, 'units' => 'bps'],
        ];
        Http::fake(function ($request) use (&$items) {
            return Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => match ($request['method']) {
                'hostgroup.get' => [['groupid' => '7', 'name' => 'Clienti']],
                'host.get' => [['hostid' => '100']],
                'item.get' => $items,
            }]);
        });

        $this->actingAs($this->operator)->getJson($url)->assertOk()
            ->assertJson(['ok' => true, 'status' => 'online'])
            ->assertJsonPath('traffic.0.units', 'bps')->assertJsonPath('traffic.0.stale', false);

        $items[0]['lastvalue'] = '0';
        $this->actingAs($this->operator)->getJson($url)->assertJson(['status' => 'offline']);

        // Un valore fermo da ore non prova niente: stato incerto.
        $items[0]['lastvalue'] = '1';
        $items[0]['lastclock'] = (string) now()->subHours(3)->timestamp;
        $this->actingAs($this->operator)->getJson($url)->assertJson(['status' => 'unknown']);

        // Nessun item riferito a questa username: mapping mancante, non un falso stato.
        $items = [];
        $this->actingAs($this->operator)->getJson($url)->assertJson(['ok' => false, 'status' => 'missing_mapping']);
    }

    public function test_the_pppoe_interface_is_resolved_by_name_then_by_type_and_comment(): void
    {
        $reader = new RouterosTrafficReader;
        $encode = new ReflectionMethod($reader, 'encodeLength');
        $sentence = fn (array $words) => implode('', array_map(fn (string $word) => $encode->invoke($reader, strlen($word)).$word, $words))."\x00";
        $resolve = new ReflectionMethod($reader, 'resolveInterface');

        // Trovata per nome esatto.
        [$client, $server] = $this->socketPair();
        fwrite($server, $sentence(['!re', '=name=<pppoe-zn000123>']).$sentence(['!done']));
        $this->assertSame('<pppoe-zn000123>', $resolve->invoke($reader, $client, 'zn000123'));

        // Nome diverso dal predefinito: la trova tra le interfacce PPPoE dal commento.
        [$client, $server] = $this->socketPair();
        fwrite($server, $sentence(['!done']).$sentence(['!done'])
            .$sentence(['!re', '=name=<pppoe-altro>', '=comment=Cliente X']).$sentence(['!re', '=name=<pppoe-legacy-7>', '=comment=ZN000123 sede Napoli']).$sentence(['!done']));
        $this->assertSame('<pppoe-legacy-7>', $resolve->invoke($reader, $client, 'zn000123'));

        // Nessuna interfaccia: null (il chiamante mostra un errore chiaro).
        [$client, $server] = $this->socketPair();
        fwrite($server, $sentence(['!done']).$sentence(['!done']).$sentence(['!re', '=name=<pppoe-altro>', '=comment=x']).$sentence(['!done']));
        $this->assertNull($resolve->invoke($reader, $client, 'zn000123'));
    }
}
