<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\ServicePlan;
use App\Models\SiteAssignment;
use App\Models\SystemAlert;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\DaneaSync\Support\DaneaLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpAssignment;
use Modules\IspNetwork\Models\NetworkAccessServer;
use Tests\TestCase;

class MapLayersAndClientListTest extends TestCase
{
    use RefreshDatabase;

    private function geolocatedSite(string $customerName, array $customer = []): CustomerSite
    {
        Queue::fake();

        return CustomerSite::factory()->for(Customer::factory()->create(['name' => $customerName, ...$customer]))
            ->create(['lat' => 40.85, 'lng' => 14.26, 'position_source' => 'manual']);
    }

    /** Sede con l'intera catena servizio -> piano -> IP, così ogni relazione annidata viene caricata. */
    private function fullyServicedSite(string $name): CustomerSite
    {
        $site = $this->geolocatedSite($name);
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id, 'ip_address_id' => IpAddress::factory()->create()->id, 'connection_type' => 'static_ip', 'pppoe_username' => null, 'pppoe_password' => null]);
        SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'status' => 'active', 'service_plan_id' => ServicePlan::factory()->create()->id, 'ip_assignment_id' => $ip->id]);

        return $site;
    }

    private function mapUser(string ...$extra): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('map.view', ...$extra);

        return $user;
    }

    public function test_customer_points_carry_state_service_plan_and_ip(): void
    {
        $site = $this->geolocatedSite('Verde Srl');
        $site->customer->update(['code' => 'C0042']);
        $plan = ServicePlan::factory()->create(['name' => 'Fibra 1G']);
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id, 'ip_address_id' => IpAddress::factory()->create(['address' => '79.1.2.3'])->id, 'connection_type' => 'static_ip', 'pppoe_username' => null, 'pppoe_password' => null]);
        SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'status' => 'active', 'service_plan_id' => $plan->id, 'ip_assignment_id' => $ip->id]);

        $this->actingAs($this->mapUser())->get(route('map'))->assertOk()
            ->assertViewHas('layers', function (array $layers) {
                $point = $layers['customers'][0];

                return $point['state'] === 'active' && $point['plan'] === 'Fibra 1G' && $point['ip'] === '79.1.2.3' && $point['customer_code'] === 'C0042';
            });
    }

    public function test_alarm_and_workorder_layers_and_state_priority(): void
    {
        $alarmSite = $this->geolocatedSite('Rosso Srl');
        SystemAlert::factory()->create(['customer_id' => $alarmSite->customer_id, 'status' => 'open', 'severity' => 'critical', 'title' => 'Link down']);
        $woSite = $this->geolocatedSite('Giallo Srl');
        WorkOrder::factory()->create(['customer_site_id' => $woSite->id, 'status' => 'in_progress']);

        $this->actingAs($this->mapUser('work_orders.view'))->get(route('map'))->assertOk()
            ->assertViewHas('layers', function (array $layers) {
                $states = collect($layers['customers'])->pluck('state', 'customer_name');

                return $states['Rosso Srl'] === 'alarm' && $states['Giallo Srl'] === 'workorder'
                    && count($layers['alarms']) === 1 && $layers['alarms'][0]['title'] === 'Link down'
                    && count($layers['workorders']) === 1 && $layers['workorders'][0]['work_order_url'] !== null;
            });
    }

    public function test_infrastructure_layers_use_pop_coordinates(): void
    {
        $pop = InfrastructurePop::factory()->create(['name' => 'POP Caserta', 'latitude' => 41.1, 'longitude' => 14.9]);
        InfrastructureNode::factory()->for($pop, 'pop')->create();
        NetworkAccessServer::factory()->for($pop, 'pop')->create(['name' => 'BRAS-CE']);
        InfrastructurePop::factory()->create(['latitude' => null, 'longitude' => null]);

        $this->actingAs($this->mapUser())->get(route('map'))
            ->assertViewHas('layers', fn (array $layers) => count($layers['pops']) === 1 && $layers['pops'][0]['pops'] === 1
                && $layers['bras'][0]['name'] === 'BRAS-CE' && $layers['bras'][0]['lat'] === 41.1);
    }

    public function test_quick_action_links_depend_on_permissions(): void
    {
        $this->geolocatedSite('Acme');

        $this->actingAs($this->mapUser())->get(route('map'))
            ->assertViewHas('layers', fn (array $l) => $l['customers'][0]['client_url'] === null && $l['customers'][0]['create_work_order_url'] === null);
        $this->actingAs($this->mapUser('clients.view', 'work_orders.assign'))->get(route('map'))
            ->assertViewHas('layers', fn (array $l) => $l['customers'][0]['client_url'] !== null && str_contains($l['customers'][0]['create_work_order_url'], 'site_id='));
    }

    public function test_popup_links_match_the_legacy_actions_and_respect_permissions(): void
    {
        $this->geolocatedSite('Acme');

        $this->actingAs($this->mapUser())->get(route('map'))->assertViewHas('layers', fn (array $l) => $l['customers'][0]['assets_url'] === null
            && $l['customers'][0]['services_url'] === null && $l['customers'][0]['diagnostics_url'] === null && $l['customers'][0]['position_source'] === 'manual');

        $this->actingAs($this->mapUser('assets.view', 'services.view', 'diagnostics.view', 'work_orders.view'))->get(route('map'))
            ->assertViewHas('layers', fn (array $l) => $l['customers'][0]['assets_url'] === route('assets.index')
                && str_contains($l['customers'][0]['services_url'], '/services') && str_contains($l['customers'][0]['diagnostics_url'], '/diagnostics')
                && $l['customers'][0]['work_orders_url'] === route('work-orders.index'))
            ->assertSee('popupBtn', false)
            ->assertSee('customerColor', false);
    }

    public function test_map_query_count_does_not_grow_with_the_number_of_sites(): void
    {
        $user = $this->mapUser();
        $count = function () use ($user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get(route('map'))->assertOk();

            return count(DB::getQueryLog());
        };

        $this->fullyServicedSite('Uno');
        $count(); // warm-up: la prima richiesta carica anche la cache dei permessi
        $few = $count();
        foreach (range(1, 6) as $i) {
            $this->fullyServicedSite("Cliente {$i}");
        }

        $this->assertSame($few, $count());
    }

    public function test_client_list_shows_service_ip_sync_and_quick_actions_without_n_plus_one(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('clients.view', 'services.view', 'work_orders.assign');
        $render = function () use ($user): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->actingAs($user)->get(route('clients.index'))->assertOk();

            return [$response, count(DB::getQueryLog())];
        };

        $site = $this->geolocatedSite('Acme Rete');
        DaneaLink::save($site->customer, 'C0777', ['synced_at' => now()]);
        $ip = IpAssignment::factory()->create(['customer_site_id' => $site->id, 'ip_address_id' => IpAddress::factory()->create(['address' => '79.9.9.9'])->id, 'connection_type' => 'static_ip', 'pppoe_username' => null, 'pppoe_password' => null]);
        SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'status' => 'active', 'service_plan_id' => ServicePlan::factory()->create(['name' => 'Radio 100'])->id, 'ip_assignment_id' => $ip->id]);

        $render(); // warm-up: la prima richiesta carica anche la cache dei permessi
        [$response, $few] = $render();
        $response->assertSee('C0777')->assertSee('Radio 100')->assertSee('79.9.9.9')->assertSee('Sincronizzato')->assertSee('Nuovo ordine di lavoro')->assertSee('40.85000');

        foreach (range(1, 6) as $i) {
            DaneaLink::save($this->fullyServicedSite("Cliente {$i}")->customer, "C{$i}", ['synced_at' => now()]);
        }
        [, $many] = $render();

        $this->assertSame($few, $many);
    }
}
