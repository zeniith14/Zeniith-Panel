<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_stat_cards_show_real_counts_not_placeholder_numbers(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        Customer::factory()->count(2)->create(['status' => 'active']);
        Customer::factory()->create(['status' => 'suspended']);
        // customer_id esplicito: senza, CustomerSite::factory() ne crea uno
        // suo con uno status casuale (vedi CustomerFactory), che sballerebbe
        // il conteggio "clienti attivi" appena verificato sopra.
        $site = CustomerSite::factory()->for(Customer::factory()->create(['status' => 'archived']))->create(['status' => 'provisioning']);
        WorkOrder::factory()->for($site, 'site')->create(['status' => 'scheduled']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertViewHas('activeCustomersCount', 2)
            ->assertViewHas('provisioningSitesCount', 1)
            ->assertViewHas('openWorkOrdersCount', 1);
    }

    public function test_the_application_shell_exposes_accessible_navigation_controls(): void
    {
        $user = User::factory()->create(['role' => 'root']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('aria-label="Navigazione principale"', false)
            // Senza "relative" gli elementi absolute (es. sr-only) allungano la
            // pagina e la barra laterale finisce prima del fondo.
            ->assertSee('relative min-w-0 flex-1 overflow-y-auto', false)
            ->assertSee('aria-label="Apri notifiche"', false)
            ->assertSee('aria-label="Apri menu utente"', false)
            ->assertSee('title="Dashboard"', false);
    }

    public function test_the_overview_lists_recent_work_order_activity_in_the_side_column(): void
    {
        $root = User::factory()->create(['role' => 'root', 'name' => 'Mario Rossi']);
        $workOrder = WorkOrder::factory()->create(['title' => 'Installazione fibra']);
        WorkOrderLog::create(['work_order_id' => $workOrder->id, 'user_id' => $root->id, 'action' => 'note_added']);

        $this->actingAs($root)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Storico delle attività')
            ->assertSee('Mario Rossi')
            ->assertSee('Installazione fibra');
    }

    public function test_recent_provisioning_sites_only_lists_sites_actually_provisioning(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $provisioning = CustomerSite::factory()->create(['status' => 'provisioning', 'name' => 'Sede in corso']);
        CustomerSite::factory()->create(['status' => 'active', 'name' => 'Sede già attiva']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Sede in corso')
            ->assertDontSee('Sede già attiva');
    }

    public function test_a_user_without_clients_create_does_not_see_the_new_customer_shortcut(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()->assertDontSee(route('clients.create'), false);
    }

    public function test_root_sees_the_new_customer_shortcut(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->get(route('dashboard'));

        $response->assertOk()->assertSee(route('clients.create'), false);
    }

    public function test_a_non_root_user_sees_the_technician_home_not_the_overview(): void
    {
        $azione = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $azione->syncPermissions(['work_orders.view']);
        $user = User::factory()->create(['role' => 'user', 'name' => 'Mario Rossi']);
        $user->assignRole($azione);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Ciao, Mario Rossi')
            ->assertDontSee('Sedi in provisioning');
    }

    public function test_technician_home_only_lists_work_orders_matching_their_own_name(): void
    {
        $azione = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $azione->syncPermissions(['work_orders.view']);
        $user = User::factory()->create(['role' => 'user', 'name' => 'Mario Rossi']);
        $user->assignRole($azione);

        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Intervento di Mario',
            'technician_name' => 'mario rossi', // maiuscole/minuscole diverse apposta
            'status' => 'scheduled',
        ]);
        WorkOrder::factory()->for($site, 'site')->create([
            'title' => 'Intervento di un altro tecnico',
            'technician_name' => 'Luca Bianchi',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Intervento di Mario')
            ->assertDontSee('Intervento di un altro tecnico');
    }

    public function test_technician_dashboard_limits_the_visible_work_order_collection(): void
    {
        $azione = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $azione->syncPermissions(['work_orders.view']);
        $user = User::factory()->create(['role' => 'user']);
        $user->assignRole($azione);
        $site = CustomerSite::factory()->create();
        WorkOrder::factory()->count(12)->for($site, 'site')->create([
            'technician_id' => $user->id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('myWorkOrdersCount', 12)
            ->assertViewHas('myWorkOrders', fn ($workOrders): bool => $workOrders->count() === 10);
    }

    public function test_technician_home_hides_work_orders_section_without_the_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()->assertDontSee('I tuoi interventi');
    }

    public function test_technician_home_quick_links_respect_permissions(): void
    {
        $azione = Role::create(['name' => 'Solo Clienti', 'guard_name' => 'web']);
        $azione->syncPermissions(['clients.view']);
        $user = User::factory()->create(['role' => 'user']);
        $user->assignRole($azione);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee(route('clients.index'), false)
            ->assertDontSee(route('network-status.index'), false);
    }

    public function test_getting_started_links_only_to_pages_the_user_can_open(): void
    {
        $this->seed(PermissionSeeder::class);
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('clients.view');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Primi passi')
            ->assertSee('Apri un cliente')
            ->assertDontSee('Gestisci un ticket')
            ->assertDontSee('Scegli le tue app');
    }
}
