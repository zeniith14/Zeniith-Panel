<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\IpBlock;
use Modules\IspNetwork\Models\IpSubnet;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Modules\IspNetwork\Models\NetworkKit;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\User;
use Modules\IspNetwork\Services\IpamUsageService;
use Modules\IspNetwork\Services\IpAssignmentService;
use Modules\IspProvisioning\Services\ProvisioningLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IpamLegacyModelTest extends TestCase
{
    use RefreshDatabase;

    private IpAssignmentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(IpAssignmentService::class);
    }

    private function operational(string $cidr = '203.0.113.0/28', ?IpBlock $block = null): IpSubnet
    {
        $block ??= IpBlock::factory()->create(['cidr' => '203.0.113.0/16']);

        return IpSubnet::factory()->create(['ip_block_id' => $block->id, 'cidr' => $cidr, 'gateway' => long2ip(ip2long(explode('/', $cidr)[0]) + 1)]);
    }

    private function service(): SiteAssignment
    {
        return SiteAssignment::factory()->create(['ip_assignment_id' => null, 'status' => 'pending']);
    }

    private function rejected(callable $callback, string $key, string $fragment): void
    {
        try {
            $callback();
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragment, $e->errors()[$key][0]);
        }
    }

    public function test_an_ip_is_created_on_demand_and_the_first_free_one_skips_the_gateway(): void
    {
        $subnet = $this->operational('203.0.113.0/29');

        $first = $this->service->assignAddress($this->service(), $subnet, null, 'static_ip');
        $second = $this->service->assignAddress($this->service(), $subnet, null, 'static_ip');

        $this->assertSame('203.0.113.2', $first->ipAddress->address);
        $this->assertSame('203.0.113.3', $second->ipAddress->address);
        $this->assertSame('assigned', $first->ipAddress->status);
        $this->assertSame('single_ip', $first->assignment_type);
    }

    public function test_a_specific_ip_must_be_usable_free_and_not_the_gateway(): void
    {
        $subnet = $this->operational('203.0.113.0/29');
        $this->service->assignAddress($this->service(), $subnet, '203.0.113.5', 'static_ip');

        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, '203.0.113.5', 'static_ip'), 'ip_address_id', 'non è disponibile');
        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, '203.0.113.0', 'static_ip'), 'ip', 'non è utilizzabile');
        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, '203.0.113.7', 'static_ip'), 'ip', 'non è utilizzabile');
        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, '10.1.1.1', 'static_ip'), 'ip', 'non è utilizzabile');
        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, '203.0.113.1', 'static_ip'), 'ip', 'gateway');
    }

    public function test_when_a_subnet_is_full_the_assignment_is_refused(): void
    {
        $subnet = $this->operational('203.0.113.0/30');
        $this->service->assignAddress($this->service(), $subnet, null, 'static_ip');

        $this->rejected(fn () => $this->service->assignAddress($this->service(), $subnet, null, 'static_ip'), 'ip', 'Nessun indirizzo libero');
    }

    public function test_a_customer_subnet_is_carved_from_the_first_free_aligned_block(): void
    {
        $parent = $this->operational('203.0.113.0/24');

        $a = $this->service->assignSubnet($this->service(), $parent, 29);
        $b = $this->service->assignSubnet($this->service(), $parent, 29);
        $c = $this->service->assignSubnet($this->service(), $parent, 28);

        $this->assertSame('203.0.113.0/29', $a->subnet->cidr);
        $this->assertSame('203.0.113.8/29', $b->subnet->cidr);
        $this->assertSame('203.0.113.16/28', $c->subnet->cidr);
        $this->assertSame('customer', $a->subnet->subnet_kind);
        $this->assertSame($parent->id, $a->subnet->parent_subnet_id);
        $this->assertSame('203.0.113.1', $a->subnet->gateway);
        $this->assertSame('subnet', $a->assignment_type);
    }

    public function test_subnet_requests_are_validated_for_alignment_containment_and_overlap(): void
    {
        $parent = $this->operational('203.0.113.0/24');
        $this->service->assignSubnet($this->service(), $parent, 29, '203.0.113.8');

        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 29, '203.0.113.8'), 'network', 'non è libera');
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 28, '203.0.113.0'), 'network', 'non è libera');
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 29, '203.0.113.12'), 'network', 'non è allineata');
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 29, '198.18.101.0'), 'network', 'non è contenuta');
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 24), 'prefix', 'Il prefisso deve essere');
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 31), 'prefix', 'Il prefisso deve essere');
    }

    public function test_singles_and_subnets_cannot_overlap_each_other(): void
    {
        $parent = $this->operational('203.0.113.0/28');
        $this->service->assignAddress($this->service(), $parent, '203.0.113.10', 'static_ip');

        // Il blocco che contiene un IP già assegnato non è libero...
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 29, '203.0.113.8'), 'network', 'non è libera');
        // ...e quello libero viene scelto saltandolo.
        $this->assertSame('203.0.113.0/29', $this->service->assignSubnet($this->service(), $parent, 29)->subnet->cidr);

        // Un IP dentro una subnet ceduta non è più assegnabile singolarmente.
        $this->rejected(fn () => $this->service->assignAddress($this->service(), $parent, '203.0.113.4', 'static_ip'), 'ip', 'subnet già assegnata');
        $this->assertNotSame('203.0.113.3', $this->service->nextFreeAddress($parent));
    }

    public function test_a_service_can_hold_several_subnets_but_only_one_primary_ip(): void
    {
        $parent = $this->operational('203.0.113.0/24');
        $service = $this->service();

        $this->service->assignSubnet($service, $parent, 29);
        $this->service->assignSubnet($service, $parent, 29);
        $this->service->assignAddress($service->fresh()->setAttribute('ip_assignment_id', null), $parent, '203.0.113.200', 'static_ip');

        $this->assertSame(3, IpAssignment::query()->where('site_assignment_id', $service->id)->where('status', 'active')->count());
    }

    public function test_releasing_a_subnet_frees_its_block_for_a_new_customer_and_keeps_the_history(): void
    {
        $parent = $this->operational('203.0.113.0/28');
        $first = $this->service->assignSubnet($this->service(), $parent, 29);
        $this->service->assignSubnet($this->service(), $parent, 29);
        $this->rejected(fn () => $this->service->assignSubnet($this->service(), $parent, 29), 'prefix', 'Nessun blocco');

        $this->service->release($first);

        $this->assertSame('released', $first->fresh()->subnet->status);
        $this->assertNotNull($first->fresh()->released_at);
        $again = $this->service->assignSubnet($this->service(), $parent, 29);
        $this->assertSame('203.0.113.0/29', $again->subnet->cidr);
        $this->assertSame(3, IpSubnet::query()->customer()->count());
    }

    public function test_terminating_a_service_releases_its_ips_and_subnets(): void
    {
        Queue::fake();
        $parent = $this->operational('203.0.113.0/24');
        $service = SiteAssignment::factory()->create(['ip_assignment_id' => null, 'status' => 'active']);
        $ip = $this->service->assignAddress($service, $parent, null, 'static_ip');
        $subnet = $this->service->assignSubnet($service, $parent, 29);

        app(ProvisioningLifecycleService::class)->transition($service, 'released', User::factory()->create(), 'Cessazione');

        $this->assertSame('released', $ip->fresh()->status);
        $this->assertSame('free', $ip->ipAddress->fresh()->status);
        $this->assertSame('released', $subnet->fresh()->status);
        $this->assertSame('released', $subnet->subnet->fresh()->status);
    }

    public function test_real_usage_is_computed_from_network_size(): void
    {
        $parent = $this->operational('203.0.113.0/28'); // 14 utilizzabili, 13 senza gateway
        $this->service->assignAddress($this->service(), $parent, null, 'static_ip');
        $this->service->assignSubnet($this->service(), $parent, 29); // 8 indirizzi ceduti

        $usage = app(IpamUsageService::class);
        $row = $usage->operationalUsage()[$parent->id];
        $summary = $usage->summary();

        $this->assertSame(13, $row['capacity']);
        $this->assertSame(9, $row['used']);
        $this->assertSame(4, $row['free']);
        $this->assertSame(69, $row['percent']);
        $this->assertSame(['subnets_total' => 1, 'ips_assigned' => 9, 'ips_free' => 4, 'ips_capacity' => 13], array_intersect_key($summary, array_flip(['subnets_total', 'ips_assigned', 'ips_free', 'ips_capacity'])));
    }

    // ---- Pagine

    private function editor(): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.view', 'ip_inventory.edit', 'ipam.assign');
        $this->actingAs($user);

        return $user;
    }

    public function test_a_block_is_created_with_origin_supplier_and_cannot_overlap_another(): void
    {
        $this->editor();

        $this->post(route('ip-inventory.blocks.store'), [
            'name' => 'Blocco Fastweb', 'cidr' => '198.18.0.5/22', 'type' => 'public', 'source_type' => 'provider', 'source_name' => 'Fastweb', 'announcer' => 'AS12874', 'status' => 'active',
        ])->assertRedirect(route('ip-inventory.index'));
        $block = IpBlock::query()->where('name', 'Blocco Fastweb')->firstOrFail();

        $this->assertSame('198.18.0.0/22', $block->cidr);
        $this->assertSame('Fastweb', $block->source_name);
        $this->post(route('ip-inventory.blocks.store'), ['name' => 'Sovrapposto', 'cidr' => '198.18.2.0/24', 'type' => 'public'])->assertSessionHasErrors('cidr');
        $this->post(route('ip-inventory.blocks.store'), ['name' => 'X', 'cidr' => '198.18.9.0/40', 'type' => 'public'])->assertSessionHasErrors('cidr');
        $this->put(route('ip-inventory.blocks.update', $block), ['name' => 'Rinominato', 'cidr' => '198.18.0.0/22', 'type' => 'public'])->assertRedirect();
        $this->assertSame('Rinominato', $block->fresh()->name);
    }

    public function test_a_block_cannot_shrink_below_its_subnets_or_be_deleted_with_subnets(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create(['cidr' => '203.0.113.0/16']);
        $this->operational('203.0.113.0/29', $block);

        $this->put(route('ip-inventory.blocks.update', $block), ['name' => 'X', 'cidr' => '80.0.0.0/16', 'type' => 'public'])->assertSessionHasErrors('cidr');
        $this->delete(route('ip-inventory.blocks.destroy', $block))->assertSessionHasErrors('ipam');
    }

    public function test_an_operational_subnet_is_validated_against_its_block_and_siblings(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create(['cidr' => '203.0.113.0/16']);
        $bras = NetworkAccessServer::factory()->create();
        $kit = NetworkKit::factory()->create();
        $payload = ['ip_block_id' => $block->id, 'cidr' => '203.0.113.0/29', 'network_access_server_id' => $bras->id, 'network_kit_id' => $kit->id, 'announcer' => 'AS1'];

        $this->post(route('ip-inventory.subnets.store'), $payload)->assertRedirect(route('ip-inventory.index'));
        $subnet = IpSubnet::query()->firstOrFail();
        $this->assertSame('203.0.113.1', $subnet->gateway);
        $this->assertSame('operational', $subnet->subnet_kind);
        $this->assertSame($bras->id, $subnet->network_access_server_id);

        $this->post(route('ip-inventory.subnets.store'), [...$payload, 'cidr' => '203.0.113.0/28'])->assertSessionHasErrors('cidr');
        $this->post(route('ip-inventory.subnets.store'), [...$payload, 'cidr' => '10.0.0.0/29'])->assertSessionHasErrors('cidr');
        $this->post(route('ip-inventory.subnets.store'), [...$payload, 'cidr' => '203.0.113.64/29', 'gateway' => '203.0.113.200'])->assertSessionHasErrors('gateway');
        $this->put(route('ip-inventory.subnets.update', $subnet), [...$payload, 'cidr' => '203.0.113.0/29', 'vlan_id' => 250])->assertRedirect();
        $this->assertSame(250, $subnet->fresh()->vlan_id);
    }

    public function test_a_subnet_cannot_change_range_or_be_deleted_while_in_use(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create(['cidr' => '203.0.113.0/16']);
        $subnet = $this->operational('203.0.113.0/24', $block);
        $this->service->assignAddress($this->service(), $subnet, '203.0.113.200', 'static_ip');
        $child = $this->service->assignSubnet($this->service(), $subnet, 29);

        $this->put(route('ip-inventory.subnets.update', $subnet), ['ip_block_id' => $block->id, 'cidr' => '203.0.113.0/28'])->assertSessionHasErrors('cidr');
        $this->delete(route('ip-inventory.subnets.destroy', $subnet))->assertSessionHasErrors('ipam');
        $this->service->release($child);
        $this->delete(route('ip-inventory.subnets.destroy', $subnet))->assertSessionHasErrors('ipam'); // ha ancora lo storico
        $this->assertDatabaseHas('ip_subnets', ['id' => $subnet->id]);

        $empty = $this->operational('198.18.101.0/29', $block);
        $this->delete(route('ip-inventory.subnets.destroy', $empty))->assertRedirect();
        $this->assertDatabaseMissing('ip_subnets', ['id' => $empty->id]);
    }

    public function test_the_page_shows_kpis_assignments_with_dates_and_supports_search_and_history(): void
    {
        $this->editor();
        $bras = NetworkAccessServer::factory()->create(['name' => 'BRAS-NA']);
        $parent = $this->operational('203.0.113.0/24');
        $parent->update(['network_access_server_id' => $bras->id]);
        $customer = Customer::factory()->create(['name' => 'Acme Fibra']);
        $site = CustomerSite::factory()->for($customer)->create();
        $plan = ServicePlan::factory()->create(['name' => 'Fibra 1G']);
        $svc = SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'service_plan_id' => $plan->id, 'label' => 'Fibra Napoli', 'ip_assignment_id' => null]);
        $ip = $this->service->assignAddress($svc, $parent, '203.0.113.50', 'static_ip');
        $this->service->assignSubnet($this->service(), $parent, 29);
        $other = $this->service->assignAddress($this->service(), $parent, '203.0.113.60', 'static_ip');
        $this->service->release($other);

        $this->get(route('ip-inventory.index'))->assertOk()
            ->assertSee('203.0.113.50')->assertSee('Acme Fibra')->assertSee('Fibra Napoli')->assertSee('BRAS-NA')->assertSee(now()->format('d/m/Y'))
            ->assertDontSee('203.0.113.60')
            ->assertViewHas('kpis', fn (array $k) => $k['subnets_total'] === 1 && $k['ips_assigned'] === 9 && $k['blocks_total'] === 1);
        $this->get(route('ip-inventory.index', ['storico' => 1]))->assertSee('203.0.113.60')->assertSee('Rilasciato');
        $this->get(route('ip-inventory.index', ['q' => 'Acme']))->assertSee('203.0.113.50')->assertDontSee('203.0.113.0/29');
        $this->get(route('ip-inventory.index', ['q' => '203.0.113.50']))->assertSee('Acme Fibra');
        $this->get(route('ip-inventory.index', ['q' => 'inesistente']))->assertSee('Nessun IP assegnato per questa ricerca');
        $this->assertSame('203.0.113.50', $ip->ipAddress->address);
    }

    public function test_the_manual_assignment_form_assigns_an_ip_or_a_subnet(): void
    {
        $this->editor();
        $subnet = $this->operational('203.0.113.0/24');
        $service = $this->service();

        $this->get(route('ip-inventory.assign.form'))->assertOk()->assertSee('203.0.113.0/24');
        $this->post(route('ip-inventory.assign'), ['site_assignment_id' => $service->id, 'ip_subnet_id' => $subnet->id, 'kind' => 'ip', 'ip' => '203.0.113.77'])->assertRedirect();
        $this->post(route('ip-inventory.assign'), ['site_assignment_id' => $service->id, 'ip_subnet_id' => $subnet->id, 'kind' => 'subnet', 'prefix' => 29])->assertRedirect();
        $this->post(route('ip-inventory.assign'), ['site_assignment_id' => $service->id, 'ip_subnet_id' => $subnet->id, 'kind' => 'subnet'])->assertSessionHasErrors('prefix');
        $this->post(route('ip-inventory.assign'), ['site_assignment_id' => $this->service()->id, 'ip_subnet_id' => $subnet->id, 'kind' => 'ip', 'ip' => '203.0.113.77'])->assertSessionHasErrors();

        $this->assertSame(1, IpAssignment::query()->where('assignment_type', 'single_ip')->count());
        $this->assertSame(1, IpAssignment::query()->where('assignment_type', 'subnet')->count());
        $this->assertSame(2, IpAddress::query()->count() + 1);
    }

    public function test_creating_a_customer_service_can_pick_an_operational_subnet_and_ip(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('services.view', 'services.manage');
        $subnet = $this->operational('203.0.113.0/29');
        $site = CustomerSite::factory()->create();
        $plan = ServicePlan::factory()->create();

        $this->actingAs($user)->post(route('customer-services.store', [$site->customer, $site]), [
            'service_plan_id' => $plan->id, 'connection_type' => 'static_ip', 'ip_subnet_id' => $subnet->id, 'ip' => '203.0.113.4',
        ])->assertRedirect();

        $this->assertSame('203.0.113.4', IpAssignment::query()->firstOrFail()->ipAddress->address);
        $this->actingAs($user)->get(route('customer-services.index', [$site->customer, $site]))->assertOk()->assertSee('203.0.113.0/29');
        $this->actingAs($user)->post(route('customer-services.store', [$site->customer, $site]), [
            'service_plan_id' => $plan->id, 'connection_type' => 'static_ip', 'ip_subnet_id' => $subnet->id, 'ip' => '203.0.113.4',
        ])->assertSessionHasErrors();
    }

    public function test_edit_and_assign_routes_require_the_right_permissions(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('ip_inventory.view');
        $block = IpBlock::factory()->create();

        $this->actingAs($viewer)->get(route('ip-inventory.index'))->assertOk();
        foreach ([['get', route('ip-inventory.blocks.create')], ['get', route('ip-inventory.subnets.create')], ['get', route('ip-inventory.blocks.edit', $block)],
            ['delete', route('ip-inventory.blocks.destroy', $block)], ['get', route('ip-inventory.assign.form')]] as [$method, $url]) {
            $this->actingAs($viewer)->{$method}($url)->assertForbidden();
        }
    }
}
