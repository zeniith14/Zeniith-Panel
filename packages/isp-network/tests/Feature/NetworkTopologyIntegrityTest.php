<?php

namespace Tests\Feature;

use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Models\NetworkAccessServer;
use App\Models\SiteAssignment;
use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspNetwork\Services\NetworkTopologyIntegrityService;
use App\Support\Network\TopologyLinkData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NetworkTopologyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private NetworkTopologyIntegrityService $topology;

    protected function setUp(): void
    {
        parent::setUp();
        $this->topology = app(NetworkTopologyIntegrityService::class);
    }

    private function port(string $type = 'sfp_plus', ?InfrastructureNode $node = null, string $status = 'available'): InfrastructureNodePort
    {
        return InfrastructureNodePort::factory()->for($node ?? InfrastructureNode::factory()->create(), 'node')->create(['port_type' => $type, 'status' => $status]);
    }

    private function data(?InfrastructureNodePort $source, ?InfrastructureNodePort $target, string $type = 'fiber', ?InfrastructureNode $sourceNode = null, ?InfrastructureNode $targetNode = null): TopologyLinkData
    {
        return new TopologyLinkData($sourceNode?->id, $targetNode?->id, $source?->id, $target?->id, $type, ['status' => 'active']);
    }

    private function assertRejected(callable $callback, string $fragment): void
    {
        try {
            $callback();
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragment, $e->errors()['topology'][0]);
        }
    }

    public function test_a_valid_link_derives_nodes_from_ports_and_marks_them_used(): void
    {
        $a = $this->port();
        $b = $this->port();

        $link = $this->topology->createLink($this->data($a, $b));

        $this->assertSame($a->infra_node_id, $link->source_node_id);
        $this->assertSame($b->infra_node_id, $link->target_node_id);
        $this->assertSame('used', $a->fresh()->status);
        $this->assertSame('used', $b->fresh()->status);
    }

    public function test_deleting_a_link_frees_its_ports(): void
    {
        $a = $this->port();
        $b = $this->port();
        $link = $this->topology->createLink($this->data($a, $b));

        $this->topology->delete($link);

        $this->assertSame('available', $a->fresh()->status);
        $this->assertSame('available', $b->fresh()->status);
    }

    public function test_a_port_already_in_a_link_is_rejected_on_either_side(): void
    {
        $a = $this->port();
        $b = $this->port();
        $c = $this->port();
        $this->topology->createLink($this->data($a, $b));

        $this->assertRejected(fn () => $this->topology->createLink($this->data($c, $a)), 'già occupata');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($b, $c)), 'già occupata');
        $this->assertDatabaseCount('infra_links', 1);
    }

    public function test_invalid_endpoints_are_rejected(): void
    {
        $node = InfrastructureNode::factory()->create();
        $a = $this->port('sfp_plus', $node);
        $sameNode = $this->port('sfp_plus', $node);
        $eth = $this->port('ethernet');
        $fiber = $this->port('sfp_plus');
        $disabled = $this->port('sfp_plus', null, 'disabled');
        $other = InfrastructureNode::factory()->create();

        $this->assertRejected(fn () => $this->topology->createLink($this->data($a, $sameNode)), 'stesso apparato');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($a, $a)), 'stessa porta');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($eth, $fiber, 'fiber')), 'non è compatibile con un link fiber');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($fiber, $disabled)), 'disabled');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($a, null)), 'entrambi i lati');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($fiber, $this->port(), 'fiber', $other)), 'non appartiene');
    }

    public function test_links_without_ports_need_two_different_nodes_and_cannot_be_duplicated(): void
    {
        $a = InfrastructureNode::factory()->create();
        $b = InfrastructureNode::factory()->create();

        $this->assertRejected(fn () => $this->topology->createLink($this->data(null, null, 'logical')), 'due apparati');
        $this->assertRejected(fn () => $this->topology->createLink($this->data(null, null, 'logical', $a, $a)), 'apparati diversi');

        $this->topology->createLink($this->data(null, null, 'logical', $a, $b));
        $this->assertRejected(fn () => $this->topology->createLink($this->data(null, null, 'logical', $b, $a)), 'Esiste già un link');
        $this->topology->createLink($this->data(null, null, 'vlan', $b, $a));
        $this->assertDatabaseCount('infra_links', 2);
    }

    public function test_updating_a_link_moves_the_used_state_to_the_new_ports(): void
    {
        $a = $this->port();
        $b = $this->port();
        $c = $this->port();
        $link = $this->topology->createLink($this->data($a, $b));

        $this->topology->updateLink($link, $this->data($a, $c));

        $this->assertSame('used', $a->fresh()->status);
        $this->assertSame('available', $b->fresh()->status);
        $this->assertSame('used', $c->fresh()->status);
    }

    public function test_a_port_in_a_link_cannot_be_disabled_or_deleted(): void
    {
        $a = $this->port();
        $this->topology->createLink($this->data($a, $this->port()));

        $this->assertRejected(fn () => $this->topology->assertPortChangeAllowed($a->fresh(), 'disabled'), 'collegata a un link');
        $this->assertRejected(fn () => $this->topology->delete($a), 'collegata a un link');
        $this->topology->assertPortChangeAllowed($a->fresh(), 'reserved');
    }

    public function test_containers_with_content_cannot_be_deleted(): void
    {
        $pop = InfrastructurePop::factory()->create();
        $rack = InfrastructureRack::factory()->for($pop, 'pop')->create();
        $node = InfrastructureNode::factory()->for($pop, 'pop')->create(['infra_rack_id' => $rack->id]);

        $this->assertRejected(fn () => $this->topology->delete($rack), 'contiene ancora degli apparati');
        $this->assertRejected(fn () => $this->topology->delete($pop), 'rack, apparati');

        $node->delete();
        $rack->delete();
        InfrastructureUplink::factory()->create(['source_pop_id' => $pop->id]);
        $this->assertRejected(fn () => $this->topology->delete($pop), 'uplink');

        InfrastructureUplink::query()->delete();
        $this->topology->delete($pop);
        $this->assertDatabaseMissing('infra_pops', ['id' => $pop->id]);
    }

    public function test_a_node_used_by_links_or_uplinks_cannot_be_deleted(): void
    {
        $inLink = InfrastructureNode::factory()->create();
        $this->topology->createLink($this->data(null, null, 'logical', $inLink, InfrastructureNode::factory()->create()));
        $inUplink = InfrastructureNode::factory()->create();
        InfrastructureUplink::factory()->create(['source_node_id' => $inUplink->id]);

        $this->assertRejected(fn () => $this->topology->delete($inLink), 'usato da link o uplink');
        $this->assertRejected(fn () => $this->topology->delete($inUplink), 'usato da link o uplink');
    }

    public function test_the_only_active_connectivity_of_a_pop_with_an_active_bras_is_protected(): void
    {
        $pop = InfrastructurePop::factory()->create();
        NetworkAccessServer::factory()->for($pop, 'pop')->create(['status' => 'active']);
        $only = InfrastructureUplink::factory()->create(['source_pop_id' => $pop->id, 'status' => 'active']);

        $this->assertRejected(fn () => $this->topology->delete($only), "unica connettività attiva del POP {$pop->name}");

        InfrastructureUplink::factory()->create(['source_pop_id' => $pop->id, 'status' => 'active']);
        $this->topology->delete($only);
        $this->assertDatabaseMissing('infra_uplinks', ['id' => $only->id]);
    }

    public function test_a_bras_with_assigned_pool_ips_cannot_be_deleted(): void
    {
        $bras = NetworkAccessServer::factory()->create();
        $subnet = IpSubnet::factory()->create(['network_access_server_id' => $bras->id]);
        $address = IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'status' => 'free']);
        app(IpAssignmentService::class)->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $address->id);

        $this->assertRejected(fn () => $this->topology->delete($bras), 'IP assegnati');
    }
}
