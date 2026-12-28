<?php

namespace Tests\Feature;

use App\Services\Network\NetworkProbeException;
use App\Services\Network\RouterosApiProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class InfrastructureLegacyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function invoke(object $target, string $method, mixed ...$arguments): mixed
    {
        $reflection = new ReflectionMethod($target, $method);

        return $reflection->invoke($target, ...$arguments);
    }

    public function test_existing_data_is_copied_into_the_pop_rack_node_port_model_without_touching_the_old_tables(): void
    {
        $now = now();
        $siteA = DB::table('infrastructure_nodes')->insertGetId(['code' => 'NODO-BARI', 'name' => 'Nodo Bari', 'address' => 'Via Roma 1', 'city' => 'Bari', 'latitude' => 41.1, 'longitude' => 16.8, 'status' => 'active', 'notes' => 'Sede principale', 'created_at' => $now, 'updated_at' => $now]);
        $siteB = DB::table('infrastructure_nodes')->insertGetId(['code' => 'NODO-ROMA', 'name' => 'Nodo Roma', 'status' => 'inactive', 'created_at' => $now, 'updated_at' => $now]);
        $popA = DB::table('infrastructure_pops')->insertGetId(['infrastructure_node_id' => $siteA, 'code' => 'POP-BA1', 'name' => 'POP Bari 1', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $popB = DB::table('infrastructure_pops')->insertGetId(['infrastructure_node_id' => $siteB, 'code' => 'POP-RM1', 'name' => 'POP Roma 1', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('infrastructure_racks')->insert(['infrastructure_pop_id' => $popA, 'name' => 'Rack 1', 'units_total' => 42, 'units_used' => 10, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        $portA = DB::table('infrastructure_node_ports')->insertGetId(['infrastructure_node_id' => $siteA, 'name' => 'sfp1', 'port_type' => 'sfp_plus', 'speed_mbps' => 10000, 'status' => 'enabled', 'created_at' => $now, 'updated_at' => $now]);
        $portB = DB::table('infrastructure_node_ports')->insertGetId(['infrastructure_node_id' => $siteB, 'name' => 'sfp1', 'port_type' => 'radio', 'status' => 'disabled', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('infrastructure_links')->insert([
            ['source_pop_id' => $popA, 'destination_pop_id' => $popB, 'source_port_id' => $portA, 'destination_port_id' => $portB, 'name' => 'BA-RM', 'medium' => 'fiber', 'capacity_mbps' => 10000, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['source_pop_id' => $popA, 'destination_pop_id' => $popB, 'source_port_id' => null, 'destination_port_id' => null, 'name' => 'BA-RM-logico', 'medium' => 'radio', 'capacity_mbps' => 500, 'status' => 'maintenance', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('infrastructure_uplinks')->insert(['infrastructure_pop_id' => $popA, 'provider' => 'Fastweb', 'reference' => 'FW-001', 'capacity_mbps' => 2000, 'handoff_type' => 'ethernet', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        foreach (['infra_uplinks', 'infra_links', 'infra_node_ports', 'infra_nodes', 'infra_racks', 'infra_pops'] as $table) {
            DB::table($table)->delete();
        }
        $migration = require base_path('packages/isp-network/database/migrations/2026_09_29_100000_create_legacy_model_infrastructure_tables.php');
        $this->invoke($migration, 'copyLegacyData');

        // Le vecchie tabelle restano intatte come archivio.
        $this->assertSame(2, DB::table('infrastructure_nodes')->count());
        $this->assertSame(2, DB::table('infrastructure_pops')->count());

        // Vecchio nodo (sede) -> POP; il vecchio POP confluisce nelle note.
        $bari = DB::table('infra_pops')->where('name', 'Nodo Bari')->first();
        $this->assertSame('nodo-bari', $bari->slug);
        $this->assertEquals(41.1, $bari->latitude);
        $this->assertStringContainsString('POP originale: POP-BA1 - POP Bari 1', $bari->notes);
        $this->assertStringContainsString('Sede principale', $bari->notes);
        $this->assertSame('retired', DB::table('infra_pops')->where('name', 'Nodo Roma')->value('status'));

        // Rack riagganciato al POP.
        $rack = DB::table('infra_racks')->first();
        $this->assertSame($bari->id, $rack->infra_pop_id);
        $this->assertSame(42, (int) $rack->rack_units);

        // Le porte finiscono su un apparato creato per l'occasione; quelle in un link risultano in uso.
        $device = DB::table('infra_nodes')->where('infra_pop_id', $bari->id)->first();
        $this->assertSame('Apparato Nodo Bari', $device->name);
        $this->assertSame('used', DB::table('infra_node_ports')->where('infra_node_id', $device->id)->value('status'));
        $this->assertSame('10000 Mbps', DB::table('infra_node_ports')->where('infra_node_id', $device->id)->value('speed'));
        $this->assertSame(['other'], DB::table('infra_node_ports')->where('name', 'sfp1')->where('status', 'disabled')->pluck('port_type')->all());

        // Link con porte -> link tra porte; senza porte -> uplink tra due POP.
        $this->assertSame(1, DB::table('infra_links')->count());
        $link = DB::table('infra_links')->first();
        $this->assertNotNull($link->source_port_id);
        $this->assertNotNull($link->source_node_id);
        $this->assertSame(2, DB::table('infra_uplinks')->count());
        $this->assertSame('maintenance', DB::table('infra_uplinks')->where('name', 'BA-RM-logico')->value('status'));
        $this->assertSame('Fastweb', DB::table('infra_uplinks')->where('provider', 'Fastweb')->value('provider'));
    }

    public function test_routeros_length_encoding_round_trips_across_every_size_class(): void
    {
        $probe = new RouterosApiProbe;

        foreach ([0, 1, 127, 128, 300, 16383, 16384, 100000, 2097151, 2097152, 300000000] as $length) {
            $encoded = $this->invoke($probe, 'encodeLength', $length);
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $encoded);
            rewind($stream);

            $this->assertSame($length, $this->invoke($probe, 'readLength', $stream), "lunghezza {$length}");
        }
    }

    public function test_routeros_conversation_is_parsed_and_auth_failures_are_reported(): void
    {
        $probe = new RouterosApiProbe;
        [$client, $server] = $this->socketPair();
        $sentence = function (array $words) use ($probe): string {
            return implode('', array_map(fn (string $word) => $this->invoke($probe, 'encodeLength', strlen($word)).$word, $words))."\x00";
        };

        fwrite($server, $sentence(['!re', '=name=BRAS-NA']).$sentence(['!done']));
        $sentences = $this->invoke($probe, 'command', $client, ['/system/identity/print']);
        $this->assertSame('BRAS-NA', $this->invoke($probe, 'firstRow', $sentences)['name']);

        fwrite($server, $sentence(['!trap', '=message=invalid user name or password (6)']).$sentence(['!done']));
        $login = $this->invoke($probe, 'command', $client, ['/login', '=name=x', '=password=y']);
        try {
            $this->invoke($probe, 'assertNotTrap', $login, NetworkProbeException::AUTH);
            $this->fail('Expected NetworkProbeException');
        } catch (NetworkProbeException $e) {
            $this->assertSame(NetworkProbeException::AUTH, $e->reason);
            $this->assertStringContainsString('invalid user name', $e->getMessage());
        }
    }

    public function test_an_unreachable_device_is_reported_as_a_connection_error(): void
    {
        try {
            (new RouterosApiProbe)->probe('127.0.0.1', 1, 'api', 'pw', false, 1.0);
            $this->fail('Expected NetworkProbeException');
        } catch (NetworkProbeException $e) {
            $this->assertSame(NetworkProbeException::CONNECTION, $e->reason);
        }
    }
}
