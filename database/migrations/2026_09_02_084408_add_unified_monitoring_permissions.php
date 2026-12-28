<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionCatalog::allPermissionNames() as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $viewerRoles = Role::query()->whereHas('permissions', fn ($query) => $query->where('name', 'audit.view'))->get();
        foreach ($viewerRoles as $role) {
            $role->givePermissionTo(['monitoring_reports.view', 'alerts.view']);
        }

        $editorRoles = Role::query()->whereHas('permissions', fn ($query) => $query->where('name', 'audit.edit'))->get();
        foreach ($editorRoles as $role) {
            $role->givePermissionTo(['monitoring_reports.edit', 'monitoring_reports.approve']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // I permessi configurati dagli amministratori non vengono rimossi in rollback.
    }
};
