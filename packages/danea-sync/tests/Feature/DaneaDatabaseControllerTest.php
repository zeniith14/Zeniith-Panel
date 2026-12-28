<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Modules\DaneaSync\Models\DaneaCustomerProfile;
use Modules\DaneaSync\Models\DaneaSyncRun;
use Modules\DaneaSync\Support\DaneaLink;
use Tests\TestCase;

class DaneaDatabaseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_root_can_access_the_complete_danea_database(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)
            ->get(route('system.danea-database.index'))
            ->assertForbidden();
        $this->actingAs($user)
            ->post(route('system.danea-database.sync'))
            ->assertForbidden();
    }

    public function test_root_sees_imported_profiles_last_sync_and_all_danea_fields(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        DaneaLink::save($customer, '00042', ['data' => ['connectivity' => true], 'synced_at' => now()]);
        DaneaCustomerProfile::factory()->for($customer)->create([
            'danea_code' => '00042',
            'name' => 'Cliente Completo Srl',
            'city' => 'Palermo',
            'extra1' => 'ZENIITH',
            'extra6' => 'Campo libero sei',
            'notes' => 'Nota importata integralmente',
        ]);
        $completedAt = now()->setTime(12, 30, 45);

        DaneaSyncRun::factory()->create([
            'completed_at' => $completedAt,
            'excluded_count' => 147,
        ]);
        $site = CustomerSite::factory()->for($customer)->create([
            'site_type' => 'legal',
            'name' => 'Sede legale Palermo',
        ]);
        DaneaLink::save($site, DaneaLink::siteId($customer, 'legal'), ['data' => ['fields' => ['SedeLegale' => 1, 'CampoDestinazione' => 'Valore sede completo']]]);
        DaneaCustomerContact::factory()->for($customer)->create([
            'name' => 'Mario Rossi',
            'is_admin_reference' => true,
            'danea_data' => ['Contatto' => 'Mario Rossi', 'CampoContatto' => 'Valore contatto completo'],
        ]);

        $this->actingAs($root)
            ->get(route('system.danea-database.index'))
            ->assertOk()
            ->assertSee('Database Danea')
            ->assertSee('Cliente Completo Srl')
            ->assertSee('00042')
            ->assertSee($completedAt->timezone('Europe/Rome')->format('d/m/Y H:i:s'))
            ->assertSee('Libero 6')
            ->assertSee('Campo libero sei')
            ->assertSee('Nota importata integralmente')
            ->assertSee('Sede legale Palermo')
            ->assertSee('Valore sede completo')
            ->assertSee('Mario Rossi')
            ->assertSee('Valore contatto completo')
            ->assertSee('Riferimento amministrativo')
            ->assertSee('Connettività Zeniith attiva');
    }

    public function test_root_can_search_the_imported_database(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        DaneaCustomerProfile::factory()->create(['name' => 'Alfa Telecom', 'danea_code' => 'ALFA-1']);
        DaneaCustomerProfile::factory()->create(['name' => 'Beta Impianti', 'danea_code' => 'BETA-1']);

        $this->actingAs($root)
            ->get(route('system.danea-database.index', ['q' => 'ALFA-1']))
            ->assertOk()
            ->assertSee('Alfa Telecom')
            ->assertDontSee('Beta Impianti');
    }

    public function test_manual_update_button_creates_only_one_pending_command(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)
            ->post(route('system.danea-database.sync'))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->actingAs($root)
            ->post(route('system.danea-database.sync'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseCount('danea_sync_commands', 1);
        $this->assertDatabaseHas('danea_sync_commands', [
            'requested_by' => $root->id,
            'status' => 'pending',
        ]);
    }
}
