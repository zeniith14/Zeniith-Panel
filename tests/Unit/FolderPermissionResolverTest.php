<?php

namespace Tests\Unit;

use App\Jobs\SyncCustomerToZammadJob;
use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerFolderManager;
use App\Support\FolderPermissionResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FolderPermissionResolverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([SyncCustomerToZammadJob::class]);
    }

    public function test_root_always_has_manage_access(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $folder = app(CustomerFolderManager::class)->rootFor(Customer::factory()->create());

        $this->assertSame('manage', app(FolderPermissionResolver::class)->levelFor($rootUser, $folder));
    }

    public function test_role_permission_is_inherited_and_direct_user_permission_wins(): void
    {
        $owner = User::factory()->create(['role' => 'root']);
        $user = User::factory()->create(['role' => 'user']);
        $role = Role::query()->create(['name' => 'Tecnici', 'guard_name' => 'web']);
        $user->assignRole($role);
        $customer = Customer::factory()->create();
        $manager = app(CustomerFolderManager::class);
        $rootFolder = $manager->rootFor($customer);
        $child = $manager->createFolder($customer, $rootFolder, 'Documenti', $owner);

        $rootFolder->permissions()->create([
            'grantee_type' => 'role', 'grantee_id' => $role->id, 'level' => 'edit', 'granted_by' => $owner->id,
        ]);

        $resolver = app(FolderPermissionResolver::class);
        $this->assertSame('edit', $resolver->levelFor($user, $child));
        $this->assertTrue($resolver->can($user, $child, 'view'));

        $child->permissions()->create([
            'grantee_type' => 'user', 'grantee_id' => $user->id, 'level' => 'none', 'granted_by' => $owner->id,
        ]);

        $this->assertSame('none', $resolver->levelFor($user, $child));
        $this->assertFalse($resolver->can($user, $child, 'view'));
    }
}
