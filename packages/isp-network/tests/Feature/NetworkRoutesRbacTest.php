<?php

namespace Tests\Feature;

use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkKit;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetworkRoutesRbacTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo($permissions);

        return $user;
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private function managedRoutes(): array
    {
        $pop = InfrastructurePop::factory()->create();
        $rack = InfrastructureRack::factory()->create();
        $node = InfrastructureNode::factory()->create();
        $port = InfrastructureNodePort::factory()->create();
        $uplink = InfrastructureUplink::factory()->create();
        $link = InfrastructureLink::factory()->create();
        $bras = NetworkAccessServer::factory()->create();
        $kit = NetworkKit::factory()->create();

        return [
            ['get', route('infrastructure.pops.create'), []],
            ['post', route('infrastructure.pops.store'), ['name' => 'X', 'status' => 'active']],
            ['get', route('infrastructure.pops.edit', $pop), []],
            ['put', route('infrastructure.pops.update', $pop), ['name' => 'Y', 'status' => 'active']],
            ['delete', route('infrastructure.pops.destroy', $pop), []],
            ['get', route('infrastructure.racks.create'), []],
            ['delete', route('infrastructure.racks.destroy', $rack), []],
            ['get', route('infrastructure.nodes.create'), []],
            ['delete', route('infrastructure.nodes.destroy', $node), []],
            ['get', route('infrastructure.nodes.ports.create', $node), []],
            ['delete', route('infrastructure.nodes.ports.destroy', [$port->node, $port]), []],
            ['delete', route('infrastructure.uplinks.destroy', $uplink), []],
            ['get', route('infrastructure.links.create'), []],
            ['delete', route('infrastructure.links.destroy', $link), []],
            ['get', route('infrastructure.bras.create'), []],
            ['post', route('infrastructure.bras.toggle', $bras), []],
            ['post', route('infrastructure.bras.test-connection', $bras), []],
            ['delete', route('infrastructure.bras.destroy', $bras), []],
            ['post', route('infrastructure.management-ips.store', $bras), ['management_ip' => '10.0.0.1']],
            ['post', route('infrastructure.kits.store'), []],
            ['delete', route('infrastructure.kits.destroy', $kit), []],
        ];
    }

    public function test_management_routes_require_network_manage(): void
    {
        $routes = $this->managedRoutes();
        $popsBefore = InfrastructurePop::query()->count();

        foreach ([$this->userWith(), $this->userWith('network.view', 'ip_inventory.edit', 'ipam.assign')] as $user) {
            foreach ($routes as [$method, $url, $payload]) {
                $this->actingAs($user)->{$method}($url, $payload)->assertForbidden();
            }
        }

        $this->assertSame($popsBefore, InfrastructurePop::query()->count());
    }

    public function test_view_only_users_can_read_every_list_but_not_write(): void
    {
        $viewer = $this->userWith('network.view');
        $node = InfrastructureNode::factory()->create();

        foreach (['pops', 'racks', 'nodes', 'uplinks', 'links', 'bras'] as $section) {
            $this->actingAs($viewer)->get(route("infrastructure.{$section}.index"))->assertOk();
        }
        $this->actingAs($viewer)->get(route('infrastructure.nodes.ports.index', $node))->assertOk();
        $this->actingAs($viewer)->post(route('infrastructure.links.store'), [])->assertForbidden();
        $this->actingAs($this->userWith())->get(route('infrastructure.pops.index'))->assertForbidden();
    }

    public function test_each_section_has_its_own_page(): void
    {
        $viewer = $this->userWith('network.view');

        $expected = ['pops' => 'Sedi fisiche della rete', 'racks' => 'Armadi installati', 'nodes' => 'Nodi infrastruttura',
            'uplinks' => 'Connettività verso provider', 'links' => 'Collegamenti tra porte', 'bras' => 'Apparati di accesso'];
        foreach ($expected as $section => $text) {
            $this->actingAs($viewer)->get(route("infrastructure.{$section}.index"))->assertOk()->assertSee($text);
        }
    }

    public function test_ipam_assignment_routes_require_ipam_assign(): void
    {
        $subnet = \Modules\IspNetwork\Models\IpSubnet::factory()->create(['cidr' => '198.18.100.0/29', 'gateway' => '198.18.100.1']);
        $assignment = SiteAssignment::factory()->create(['ip_assignment_id' => null]);
        $payload = ['site_assignment_id' => $assignment->id, 'ip_subnet_id' => $subnet->id, 'kind' => 'ip', 'connection_type' => 'static_ip'];

        $this->actingAs($this->userWith('network.manage', 'ip_inventory.edit'))->post(route('ip-inventory.assign'), $payload)->assertForbidden();
        $this->actingAs($this->userWith('ip_inventory.view'))->get(route('ip-inventory.assign.form'))->assertForbidden();
        $this->assertSame(0, IpAssignment::query()->count());

        $operator = $this->userWith('ipam.assign');
        $this->actingAs($operator)->post(route('ip-inventory.assign'), $payload)->assertRedirect(route('ip-inventory.index'));
        $ip = IpAssignment::query()->firstOrFail();
        $this->assertSame('assigned', $ip->ipAddress->status);

        $this->actingAs($this->userWith('network.manage'))->post(route('ip-inventory.assignments.release', $ip))->assertForbidden();
        $this->actingAs($operator)->post(route('ip-inventory.assignments.release', $ip))->assertRedirect();
        $this->assertSame('free', $ip->ipAddress->fresh()->status);
    }
    public function test_management_ips_keep_exactly_one_primary(): void
    {
        $user = $this->userWith('network.manage');
        $bras = NetworkAccessServer::factory()->create();

        $this->actingAs($user)->post(route('infrastructure.management-ips.store', $bras), ['management_ip' => '10.0.0.1']);
        $this->actingAs($user)->post(route('infrastructure.management-ips.store', $bras), ['management_ip' => '10.0.0.2', 'is_primary' => true]);

        $this->assertSame(['10.0.0.2'], $bras->managementIps()->where('is_primary', true)->pluck('management_ip')->all());
    }
}
