<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // Nessuna azione lo riceve da sola: finché non lo si assegna, le
        // numerazioni le cambia solo il root.
        Permission::query()->firstOrCreate(['name' => 'sequences.edit', 'guard_name' => 'web']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'sequences.edit')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
