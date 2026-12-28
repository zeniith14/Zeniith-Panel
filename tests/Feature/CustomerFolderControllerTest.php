<?php

namespace Tests\Feature;

use App\Jobs\SyncCustomerToZammadJob;
use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\User;
use App\Support\CustomerDriveDisk;
use App\Support\CustomerFolderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerFolderControllerTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncCustomerToZammadJob::class]);
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'zeniith-customer-folders-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_root_can_manage_files_and_the_trash_lifecycle(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $rootFolder = app(CustomerFolderManager::class)->rootFor($customer);

        $this->actingAs($rootUser)
            ->get(route('customer-folders.index', $customer))
            ->assertOk()
            ->assertSee($customer->name)
            ->assertSee('Archivio privato del cliente');

        $this->post(route('customer-folders.folder.store', $customer), [
            'parent_id' => $rootFolder->id,
            'name' => 'Contratti',
        ])->assertRedirect();

        $folder = CustomerFolderItem::query()->where('name', 'Contratti')->firstOrFail();
        $this->post(route('customer-folders.file.store', $customer), [
            'parent_id' => $folder->id,
            'file' => UploadedFile::fake()->createWithContent('contratto.pdf', '%PDF-1.4 test'),
        ])->assertRedirect();

        $file = CustomerFolderItem::query()->where('type', 'file')->firstOrFail();
        $this->assertTrue(app(CustomerDriveDisk::class)->forCustomer($customer)->exists($file->disk_filename));

        $this->get(route('customer-folders.download', [$customer, $file]))
            ->assertOk()
            ->assertDownload('contratto.pdf');

        $this->patch(route('customer-folders.rename', [$customer, $file]), ['name' => 'contratto firmato.pdf'])
            ->assertRedirect();
        $this->assertDatabaseHas('customer_folder_items', ['id' => $file->id, 'name' => 'contratto firmato.pdf']);

        $this->delete(route('customer-folders.destroy', [$customer, $folder]))->assertRedirect();
        $this->assertSoftDeleted('customer_folder_items', ['id' => $folder->id]);
        $this->assertSoftDeleted('customer_folder_items', ['id' => $file->id]);

        $this->post(route('customer-folders.restore', [$customer, $folder]))->assertRedirect();
        $this->assertDatabaseHas('customer_folder_items', ['id' => $file->id, 'deleted_at' => null]);

        $this->delete(route('customer-folders.destroy', [$customer, $folder]))->assertRedirect();
        $this->delete(route('customer-folders.force-destroy', [$customer, $folder]))->assertRedirect();
        $this->assertDatabaseMissing('customer_folder_items', ['id' => $folder->id]);
        $this->assertDatabaseMissing('customer_folder_items', ['id' => $file->id]);
        $this->assertFalse(app(CustomerDriveDisk::class)->forCustomer($customer)->exists($file->disk_filename));
    }

    public function test_an_item_from_another_customer_cannot_be_opened_or_used_as_parent(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $firstCustomer = Customer::factory()->create();
        $secondCustomer = Customer::factory()->create();
        $folder = app(CustomerFolderManager::class)->createFolder(
            $firstCustomer,
            app(CustomerFolderManager::class)->rootFor($firstCustomer),
            'Riservata',
            $rootUser,
        );

        $this->actingAs($rootUser)
            ->get(route('customer-folders.show', [$secondCustomer, $folder]))
            ->assertNotFound();

        $this->post(route('customer-folders.folder.store', $secondCustomer), [
            'parent_id' => $folder->id,
            'name' => 'Intrusione',
        ])->assertNotFound();

        $this->assertDatabaseMissing('customer_folder_items', ['customer_id' => $secondCustomer->id, 'name' => 'Intrusione']);
    }

    public function test_permissions_are_inherited_and_a_child_can_explicitly_deny_access(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $user = User::factory()->create(['role' => 'user']);
        $customer = Customer::factory()->create();
        $manager = app(CustomerFolderManager::class);
        $rootFolder = $manager->rootFor($customer);
        $child = $manager->createFolder($customer, $rootFolder, 'Contabilità', $rootUser);

        $this->actingAs($user)->get(route('customer-folders.index', $customer))->assertForbidden();

        $rootFolder->permissions()->create([
            'grantee_type' => 'user', 'grantee_id' => $user->id, 'level' => 'view', 'granted_by' => $rootUser->id,
        ]);

        $this->get(route('customer-folders.index', $customer))->assertOk();
        $this->post(route('customer-folders.folder.store', $customer), [
            'parent_id' => $rootFolder->id, 'name' => 'Non consentita',
        ])->assertForbidden();

        $child->permissions()->create([
            'grantee_type' => 'user', 'grantee_id' => $user->id, 'level' => 'none', 'granted_by' => $rootUser->id,
        ]);

        $this->get(route('customer-folders.show', [$customer, $child]))->assertForbidden();
    }

    public function test_invalid_permission_update_does_not_remove_existing_grants(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $user = User::factory()->create(['role' => 'user']);
        $customer = Customer::factory()->create();
        $rootFolder = app(CustomerFolderManager::class)->rootFor($customer);
        $rootFolder->permissions()->create([
            'grantee_type' => 'user', 'grantee_id' => $user->id, 'level' => 'view', 'granted_by' => $rootUser->id,
        ]);

        $this->actingAs($rootUser)->put(route('customer-folders.permissions.update', [$customer, $rootFolder]), [
            'grants' => [['type' => 'user', 'id' => 999999, 'level' => 'manage']],
        ])->assertSessionHasErrors('grants.0.id');

        $this->assertDatabaseHas('customer_folder_permissions', [
            'folder_item_id' => $rootFolder->id,
            'grantee_type' => 'user',
            'grantee_id' => $user->id,
            'level' => 'view',
        ]);
    }

    public function test_purge_command_removes_expired_trash_and_physical_files(): void
    {
        $rootUser = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $rootFolder = app(CustomerFolderManager::class)->rootFor($customer);
        $this->actingAs($rootUser)->post(route('customer-folders.file.store', $customer), [
            'parent_id' => $rootFolder->id,
            'file' => UploadedFile::fake()->createWithContent('vecchio.pdf', '%PDF-1.4 old'),
        ])->assertRedirect();
        $file = CustomerFolderItem::query()->where('type', 'file')->firstOrFail();
        app(CustomerFolderManager::class)->trash($file, $rootUser);
        CustomerFolderItem::onlyTrashed()->whereKey($file->id)->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('customer-folders:purge-trash --days=30')->assertSuccessful();

        $this->assertDatabaseMissing('customer_folder_items', ['id' => $file->id]);
        $this->assertFalse(app(CustomerDriveDisk::class)->forCustomer($customer)->exists($file->disk_filename));
    }
}
