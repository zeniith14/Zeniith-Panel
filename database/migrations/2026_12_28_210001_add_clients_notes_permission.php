<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $notes = Permission::query()->firstOrCreate(['name' => 'clients.notes', 'guard_name' => 'web']);

        // Chi poteva già modificare i clienti può anche annotarli: nessuno
        // deve riaprire le azioni esistenti per usare la nuova scheda.
        $edit = Permission::query()->where(['name' => 'clients.edit', 'guard_name' => 'web'])->first();
        $edit?->roles->each(fn ($role) => $role->givePermissionTo($notes));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'clients.notes')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
