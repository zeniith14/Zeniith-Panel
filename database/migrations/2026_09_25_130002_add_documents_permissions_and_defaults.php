<?php

use App\Support\Documents\DefaultDocumentPlaceholders;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    private const PERMISSIONS = ['documents.view', 'documents.create', 'documents.void', 'documents.templates_manage'];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::ensureDefaultTemplate();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::PERMISSIONS)->delete();
    }
};
