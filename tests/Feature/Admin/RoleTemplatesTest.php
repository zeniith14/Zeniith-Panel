<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\Plugins\PluginRepository;
use App\Support\Roles\RoleTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_template_creates_the_role_at_the_bottom_of_the_hierarchy(): void
    {
        Role::create(['name' => 'Capo', 'guard_name' => 'web', 'position' => 1]);

        $this->actingAs($this->root())->post(route('admin.roles.from-template', 'venditore'))
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::findByName('Venditore', 'web');
        $this->assertSame(0, (int) $role->position);
        $this->assertTrue($role->hasPermissionTo('leads.create'));
        $this->assertTrue($role->hasPermissionTo('clients.edit'));
        $this->assertFalse($role->hasPermissionTo('leads.delete'));
    }

    public function test_an_existing_role_only_gains_the_missing_permissions(): void
    {
        $role = Role::create(['name' => 'tecnico', 'guard_name' => 'web', 'position' => 3]);
        $this->actingAs($this->root())->post(route('admin.roles.from-template', 'venditore'));
        $role->givePermissionTo(Role::findByName('Venditore', 'web')->permissions->firstWhere('name', 'clients.create'));

        $this->post(route('admin.roles.from-template', 'tecnico'));

        $this->assertSame(1, Role::query()->whereRaw('lower(name) = ?', ['tecnico'])->count());
        $this->assertSame(3, (int) $role->refresh()->position);
        $this->assertTrue($role->hasPermissionTo('clients.create'));
        $this->assertTrue($role->hasPermissionTo('work_orders.complete'));
    }

    public function test_only_a_root_can_add_a_template_and_unknown_ones_are_not_found(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->post(route('admin.roles.from-template', 'venditore'))->assertForbidden();
        $this->actingAs($this->root())->post(route('admin.roles.from-template', 'inesistente'))->assertNotFound();
        $this->assertSame(0, Role::count());
    }

    public function test_templates_only_offer_permissions_that_exist(): void
    {
        $declared = app(PluginRepository::class)->all()->flatMap(
            fn ($plugin): array => collect($plugin->roles)->flatten()->all(),
        );

        $this->assertSame([], $declared->diff(PermissionCatalog::allPermissionNames())->values()->all());

        foreach (app(RoleTemplates::class)->all() as $template) {
            $this->assertNotEmpty($template->permissions, $template->key);
        }
    }

    private function root(): User
    {
        return User::factory()->create(['role' => 'root']);
    }
}
