<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::query()->firstOrCreate(['name' => 'services.control', 'guard_name' => 'web']);
        $legacy = Permission::query()->where('name', 'services.view')->first();

        if ($legacy !== null) {
            foreach (DB::table('role_has_permissions')->where('permission_id', $legacy->id)->get() as $row) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission->id, 'role_id' => $row->role_id]);
            }
            foreach (DB::table('model_has_permissions')->where('permission_id', $legacy->id)->get() as $row) {
                DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $permission->id, 'model_type' => $row->model_type, 'model_id' => $row->model_id]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'services.control')->delete();
    }
};
