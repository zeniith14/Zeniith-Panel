<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /** Nuovo permesso => permesso legacy da cui ereditare i grant esistenti. */
    private const MAP = [
        'network.view' => 'infrastructure.view',
        'network.manage' => 'infrastructure.edit',
        'ipam.assign' => 'ip_inventory.edit',
    ];

    public function up(): void
    {
        foreach (self::MAP as $new => $legacy) {
            $newPermission = Permission::query()->firstOrCreate(['name' => $new, 'guard_name' => 'web']);
            $legacyPermission = Permission::query()->where('name', $legacy)->first();
            if ($legacyPermission === null) {
                continue;
            }

            foreach (DB::table('role_has_permissions')->where('permission_id', $legacyPermission->id)->get() as $row) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $newPermission->id, 'role_id' => $row->role_id]);
            }
            foreach (DB::table('model_has_permissions')->where('permission_id', $legacyPermission->id)->get() as $row) {
                DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $newPermission->id, 'model_type' => $row->model_type, 'model_id' => $row->model_id]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', array_keys(self::MAP))->delete();
    }
};
