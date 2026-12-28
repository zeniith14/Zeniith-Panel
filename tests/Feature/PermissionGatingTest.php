<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Verifica end-to-end che un'azione personalizzata conceda esattamente
 * (e solo) quello che dichiara - il cuore del sistema di permessi granulari
 * richiesto: "creo un'azione Tecnico e gli metto cosa può vedere e fare,
 * poi un'azione PM e gli dico cosa può vedere e fare".
 */
class PermissionGatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_no_azione_sees_nothing_module_specific(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($user)->get(route('work-orders.index'))->assertForbidden();
        $this->actingAs($user)->get(route('danea.index'))->assertForbidden();
    }

    public function test_an_azione_grants_access_only_to_its_own_permissions(): void
    {
        $onlyBilling = Role::create(['name' => 'Solo Fatturazione', 'guard_name' => 'web']);
        $onlyBilling->syncPermissions(['danea.view']);

        $user = User::factory()->create(['role' => 'user']);
        $user->assignRole($onlyBilling);

        $this->actingAs($user)->get(route('danea.index'))->assertOk();
        $this->actingAs($user)->get(route('clients.index'))->assertForbidden();
        $this->actingAs($user)->get(route('work-orders.index'))->assertForbidden();
    }

    public function test_a_user_can_have_two_azioni_combined(): void
    {
        $tecnico = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $tecnico->syncPermissions(['work_orders.view']);

        $pm = Role::create(['name' => 'Project Manager', 'guard_name' => 'web']);
        $pm->syncPermissions(['clients.view', 'work_orders.assign']);

        $user = User::factory()->create(['role' => 'user']);
        $user->assignRole([$tecnico, $pm]);

        $this->actingAs($user)->get(route('work-orders.index'))->assertOk();
        $this->actingAs($user)->get(route('clients.index'))->assertOk();
        $this->assertTrue($user->can('work_orders.assign'));
    }

    public function test_root_bypasses_every_permission_without_any_azione_assigned(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)->get(route('clients.index'))->assertOk();
        $this->actingAs($root)->get(route('work-orders.index'))->assertOk();
        $this->actingAs($root)->get(route('danea.index'))->assertOk();
        $this->actingAs($root)->get(route('network-status.index'))->assertOk();
        $this->assertTrue($root->roles->isEmpty());
    }
}
