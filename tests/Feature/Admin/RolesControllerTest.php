<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_root_user_cannot_access_roles_management(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.roles.create'))->assertForbidden();
    }

    public function test_root_can_open_the_create_and_edit_azione_forms(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $role = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);

        $this->actingAs($root)->get(route('admin.roles.create'))->assertOk()->assertSee('Nuova azione');
        $this->actingAs($root)->get(route('admin.roles.edit', $role))->assertOk()->assertSee('Modifica «Tecnico»');
        $this->actingAs($root)->get(route('admin.roles.index'))->assertOk();
    }

    public function test_root_can_create_an_azione_with_specific_permissions(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($root)->post(route('admin.roles.store'), [
            'name' => 'Project Manager',
            'permissions' => ['work_orders.view', 'work_orders.assign', 'clients.view'],
        ]);

        $response->assertRedirect(route('admin.roles.index'));

        $role = Role::where('name', 'Project Manager')->first();
        $this->assertNotNull($role);
        $this->assertTrue($role->hasPermissionTo('work_orders.assign'));
        $this->assertTrue($role->hasPermissionTo('clients.view'));
        $this->assertFalse($role->hasPermissionTo('clients.edit'));
    }

    public function test_role_name_must_be_unique(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);

        $response = $this->actingAs($root)->post(route('admin.roles.store'), [
            'name' => 'Tecnico',
            'permissions' => [],
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_root_can_update_an_azione_permissions(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $role = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);
        $role->syncPermissions(['clients.view']);

        $response = $this->actingAs($root)->put(route('admin.roles.update', $role), [
            'name' => 'Tecnico',
            'permissions' => ['clients.view', 'work_orders.view', 'work_orders.assign'],
        ]);

        $response->assertRedirect(route('admin.roles.index'));
        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('work_orders.assign'));
    }

    public function test_root_can_delete_an_azione(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $role = Role::create(['name' => 'Da eliminare', 'guard_name' => 'web']);

        $response = $this->actingAs($root)->delete(route('admin.roles.destroy', $role));

        $response->assertRedirect();
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_a_new_azione_is_created_above_all_the_existing_ones(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        Role::create(['name' => 'Tecnico', 'guard_name' => 'web', 'position' => 5]);

        $this->actingAs($root)->post(route('admin.roles.store'), [
            'name' => 'Project Manager',
            'permissions' => [],
        ]);

        $pm = Role::where('name', 'Project Manager')->firstOrFail();
        $this->assertGreaterThan(5, $pm->position);
    }

    public function test_root_can_reorder_the_azioni_hierarchy(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $tecnico = Role::create(['name' => 'Tecnico', 'guard_name' => 'web', 'position' => 1]);
        $pm = Role::create(['name' => 'Project Manager', 'guard_name' => 'web', 'position' => 2]);

        // Il primo id inviato è quello con più autorità - qui invertiamo
        // l'ordine rispetto a quello attuale.
        $response = $this->actingAs($root)->postJson(route('admin.roles.reorder'), [
            'order' => [$tecnico->id, $pm->id],
        ]);

        $response->assertOk();
        $this->assertGreaterThan($pm->fresh()->position, $tecnico->fresh()->position);
    }

    public function test_a_non_root_user_cannot_reorder_the_azioni_hierarchy(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $role = Role::create(['name' => 'Tecnico', 'guard_name' => 'web']);

        $this->actingAs($user)->postJson(route('admin.roles.reorder'), [
            'order' => [$role->id],
        ])->assertForbidden();
    }
}
