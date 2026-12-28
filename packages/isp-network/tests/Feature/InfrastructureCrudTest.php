<?php

namespace Tests\Feature;

use App\Contracts\NetworkDeviceProbe;
use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\NetworkAccessServer;
use App\Models\User;
use App\Services\Network\NetworkProbeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InfrastructureCrudTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('network.view', 'network.manage');

        return $this->actingAs($user)->app['auth']->user();
    }

    public function test_pop_crud_with_generated_unique_slugs(): void
    {
        $this->manager();

        $this->post(route('infrastructure.pops.store'), ['name' => 'POP Aversa', 'status' => 'active', 'city' => 'Aversa', 'latitude' => 40.97, 'longitude' => 14.2])
            ->assertRedirect(route('infrastructure.pops.index'));
        $this->post(route('infrastructure.pops.store'), ['name' => 'POP Aversa', 'status' => 'planned']);

        $pops = InfrastructurePop::query()->orderBy('id')->get();
        $this->assertSame('pop-aversa', $pops[0]->slug);
        $this->assertSame('pop-aversa-2', $pops[1]->slug);

        $this->put(route('infrastructure.pops.update', $pops[0]), ['name' => 'POP Aversa Nord', 'status' => 'maintenance', 'slug' => 'pop-aversa-2'])
            ->assertSessionHasErrors('slug');
        $this->put(route('infrastructure.pops.update', $pops[0]), ['name' => 'POP Aversa Nord', 'status' => 'maintenance'])->assertSessionHasNoErrors();
        $this->assertSame('pop-aversa-nord', $pops[0]->fresh()->slug);
        $this->get(route('infrastructure.pops.edit', $pops[0]))->assertOk()->assertSee('POP Aversa Nord');

        $this->post(route('infrastructure.pops.store'), ['name' => 'X', 'status' => 'active', 'latitude' => 41])->assertSessionHasErrors('longitude');

        $this->delete(route('infrastructure.pops.destroy', $pops[1]))->assertRedirect(route('infrastructure.pops.index'));
        $this->assertDatabaseMissing('infra_pops', ['id' => $pops[1]->id]);
    }

    public function test_pop_with_content_shows_the_integrity_message_instead_of_deleting(): void
    {
        $this->manager();
        $pop = InfrastructurePop::factory()->create();
        InfrastructureRack::factory()->for($pop, 'pop')->create();

        $this->delete(route('infrastructure.pops.destroy', $pop))->assertSessionHasErrors('topology');
        $this->assertDatabaseHas('infra_pops', ['id' => $pop->id]);
    }

    public function test_rack_and_node_crud_and_rack_must_belong_to_the_selected_pop(): void
    {
        $this->manager();
        $pop = InfrastructurePop::factory()->create();
        $otherPop = InfrastructurePop::factory()->create();

        $this->post(route('infrastructure.racks.store'), ['name' => 'Rack A', 'status' => 'active', 'infra_pop_id' => $pop->id, 'rack_units' => 42])
            ->assertRedirect(route('infrastructure.racks.index'));
        $rack = InfrastructureRack::query()->firstOrFail();

        $this->post(route('infrastructure.nodes.store'), ['name' => 'Router A', 'node_type' => 'router', 'status' => 'active', 'infra_pop_id' => $otherPop->id, 'infra_rack_id' => $rack->id])
            ->assertSessionHasErrors('infra_rack_id');

        $this->post(route('infrastructure.nodes.store'), ['name' => 'Router A', 'node_type' => 'router', 'status' => 'active', 'infra_pop_id' => $pop->id, 'infra_rack_id' => $rack->id, 'management_ip' => '10.10.0.1', 'vendor' => 'MikroTik'])
            ->assertRedirect(route('infrastructure.nodes.index'));
        $node = InfrastructureNode::query()->firstOrFail();
        $this->assertSame('router-a', $node->slug);

        $this->post(route('infrastructure.nodes.store'), ['name' => 'X', 'node_type' => 'router', 'status' => 'active', 'management_ip' => 'not-an-ip'])->assertSessionHasErrors('management_ip');
        $this->get(route('infrastructure.nodes.index'))->assertOk()->assertSee('Router A')->assertSee('10.10.0.1');
        $this->put(route('infrastructure.nodes.update', $node), ['name' => 'Router B', 'node_type' => 'switch', 'status' => 'active'])->assertRedirect();
        $this->assertSame('switch', $node->fresh()->node_type);

        $this->delete(route('infrastructure.racks.destroy', $rack))->assertSessionHasErrors('topology');
        $this->delete(route('infrastructure.nodes.destroy', $node))->assertRedirect(route('infrastructure.nodes.index'));
        $this->delete(route('infrastructure.racks.destroy', $rack))->assertRedirect(route('infrastructure.racks.index'));
    }

    public function test_ports_are_managed_per_node_with_unique_names(): void
    {
        $this->manager();
        $node = InfrastructureNode::factory()->create();
        $other = InfrastructureNode::factory()->create();

        $this->post(route('infrastructure.nodes.ports.store', $node), ['name' => 'ether1', 'port_type' => 'ethernet', 'status' => 'available', 'speed' => '1 Gbps'])
            ->assertRedirect(route('infrastructure.nodes.ports.index', $node));
        $this->post(route('infrastructure.nodes.ports.store', $node), ['name' => 'ether1', 'port_type' => 'ethernet', 'status' => 'available'])->assertSessionHasErrors('name');
        $this->post(route('infrastructure.nodes.ports.store', $other), ['name' => 'ether1', 'port_type' => 'ethernet', 'status' => 'available'])->assertSessionHasNoErrors();

        $port = $node->ports()->firstOrFail();
        $this->get(route('infrastructure.nodes.ports.index', $node))->assertOk()->assertSee('ether1');
        $this->put(route('infrastructure.nodes.ports.update', [$node, $port]), ['name' => 'ether1', 'port_type' => 'sfp', 'status' => 'reserved'])->assertRedirect();
        $this->assertSame('reserved', $port->fresh()->status);

        // La porta di un altro apparato non è raggiungibile da questo percorso.
        $this->put(route('infrastructure.nodes.ports.update', [$other, $port]), ['name' => 'x', 'port_type' => 'sfp', 'status' => 'reserved'])->assertNotFound();
        $this->delete(route('infrastructure.nodes.ports.destroy', [$node, $port]))->assertRedirect();
        $this->assertDatabaseMissing('infra_node_ports', ['id' => $port->id]);
    }

    public function test_uplink_crud(): void
    {
        $this->manager();
        $pop = InfrastructurePop::factory()->create();

        $this->post(route('infrastructure.uplinks.store'), ['name' => 'Transito Fastweb', 'source_pop_id' => $pop->id, 'provider' => 'Fastweb', 'circuit_code' => 'FW-1', 'capacity_mbps' => 2000, 'status' => 'active'])
            ->assertRedirect(route('infrastructure.uplinks.index'));
        $uplink = InfrastructureUplink::query()->firstOrFail();
        $this->get(route('infrastructure.uplinks.index'))->assertOk()->assertSee('Fastweb')->assertSee('2000 Mbps');

        $this->post(route('infrastructure.uplinks.store'), ['name' => 'X', 'source_pop_id' => $pop->id, 'target_pop_id' => $pop->id, 'status' => 'active'])->assertSessionHasErrors('source_pop_id');
        $this->delete(route('infrastructure.uplinks.destroy', $uplink))->assertRedirect(route('infrastructure.uplinks.index'));
    }

    public function test_link_crud_through_the_ui_keeps_port_state_in_sync(): void
    {
        $this->manager();
        $a = InfrastructureNodePort::factory()->create(['port_type' => 'sfp_plus']);
        $b = InfrastructureNodePort::factory()->create(['port_type' => 'sfp_plus']);
        $payload = ['source_port_id' => $a->id, 'target_port_id' => $b->id, 'link_type' => 'fiber', 'status' => 'active', 'relationship_role' => 'backhaul', 'topology_tier' => 'core', 'vlan' => '100', 'is_customer_edge' => '0'];

        $this->post(route('infrastructure.links.store'), $payload)->assertRedirect(route('infrastructure.links.index'));
        $link = InfrastructureLink::query()->firstOrFail();
        $this->assertSame('used', $a->fresh()->status);
        $this->get(route('infrastructure.links.index'))->assertOk()->assertSee('Backhaul')->assertSee('100');

        $this->post(route('infrastructure.links.store'), [...$payload, 'target_port_id' => InfrastructureNodePort::factory()->create()->id])->assertSessionHasErrors('topology');
        $this->put(route('infrastructure.links.update', $link), [...$payload, 'status' => 'maintenance'])->assertRedirect();
        $this->assertSame('maintenance', $link->fresh()->status);

        $this->delete(route('infrastructure.links.destroy', $link))->assertRedirect(route('infrastructure.links.index'));
        $this->assertSame('available', $a->fresh()->status);
    }

    public function test_bras_crud_stores_the_api_password_encrypted_and_never_shows_it(): void
    {
        $this->manager();
        $pop = InfrastructurePop::factory()->create();

        $this->post(route('infrastructure.bras.store'), [
            'name' => 'BRAS Napoli', 'device_type' => 'mikrotik', 'status' => 'active', 'infra_pop_id' => $pop->id,
            'management_ip' => '10.0.0.1', 'api_username' => 'api', 'api_password' => 'S3greta!', 'api_ssl' => '1',
        ])->assertRedirect();
        $bras = NetworkAccessServer::query()->where('name', 'BRAS Napoli')->firstOrFail();

        $this->assertSame('bras-napoli', $bras->code);
        $this->assertSame('S3greta!', $bras->api_password);
        $this->assertNotSame('S3greta!', DB::table('network_access_servers')->where('id', $bras->id)->value('api_password'));
        $this->get(route('infrastructure.bras.edit', $bras))->assertOk()->assertDontSee('S3greta!')->assertSee('Già salvata');
        $this->get(route('infrastructure.bras.index'))->assertOk()->assertDontSee('S3greta!');

        $this->put(route('infrastructure.bras.update', $bras), ['name' => 'BRAS Napoli 2', 'device_type' => 'mikrotik', 'status' => 'active', 'api_username' => 'api2', 'api_password' => ''])->assertRedirect();
        $this->assertSame('S3greta!', $bras->fresh()->api_password);
        $this->assertSame('api2', $bras->fresh()->api_username);

        $this->post(route('infrastructure.bras.toggle', $bras))->assertRedirect();
        $this->assertSame('maintenance', $bras->fresh()->status);
        $this->delete(route('infrastructure.bras.destroy', $bras))->assertRedirect(route('infrastructure.bras.index'));
    }

    public function test_bras_connection_test_reports_success_failures_and_missing_data(): void
    {
        $this->manager();
        $bras = NetworkAccessServer::factory()->create(['management_ip' => '10.0.0.1', 'api_username' => 'api', 'api_password' => 'pw', 'api_ssl' => true]);
        $probe = new class implements NetworkDeviceProbe
        {
            public ?NetworkProbeException $failure = null;

            public array $seen = [];

            public function probe(string $host, int $port, string $username, string $password, bool $tls, float $timeout = 4.0): array
            {
                $this->seen = [$host, $port, $username, $password, $tls];
                if ($this->failure) {
                    throw $this->failure;
                }

                return ['identity' => 'BRAS-NA', 'version' => '7.15', 'uptime' => '3d', 'board' => 'CCR2004', 'model' => 'tile'];
            }
        };
        $this->app->instance(NetworkDeviceProbe::class, $probe);

        $this->postJson(route('infrastructure.bras.test-connection', $bras))
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.identity', 'BRAS-NA')->assertJsonPath('data.transport', 'api-ssl');
        $this->assertSame(['10.0.0.1', 8729, 'api', 'pw', true], $probe->seen);

        $probe->failure = new NetworkProbeException('Utente o password errati.', NetworkProbeException::AUTH);
        $this->postJson(route('infrastructure.bras.test-connection', $bras))->assertOk()->assertJsonPath('success', false)->assertJsonPath('reason', 'auth');

        $noHost = NetworkAccessServer::factory()->create(['management_ip' => null, 'hostname' => null]);
        $this->postJson(route('infrastructure.bras.test-connection', $noHost))->assertStatus(422)->assertJsonPath('success', false);
        $noCredentials = NetworkAccessServer::factory()->create(['management_ip' => '10.0.0.9']);
        $this->postJson(route('infrastructure.bras.test-connection', $noCredentials))->assertStatus(422);
    }

    public function test_the_sidebar_lists_the_seven_legacy_sections_and_highlights_only_the_current_one(): void
    {
        $user = $this->manager();
        $user->givePermissionTo('ip_inventory.view');

        $page = $this->get(route('infrastructure.links.index'))->assertOk();
        foreach (['Nodi infrastruttura', 'POP', 'Rack', 'Uplink', 'Link topologia', 'BRAS / NAS', 'IP pubblici / subnet'] as $label) {
            $page->assertSee($label);
        }
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/aria-label="Link topologia"\s+aria-current="page"/', $html);
        $this->assertDoesNotMatchRegularExpression('/aria-label="Uplink"\s+aria-current="page"/', $html);
        $this->assertDoesNotMatchRegularExpression('/aria-label="BRAS \/ NAS"\s+aria-current="page"/', $html);
    }
}
