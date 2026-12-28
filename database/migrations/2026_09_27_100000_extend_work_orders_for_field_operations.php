<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            $table->string('code', 30)->nullable()->unique()->after('id');
            $table->unsignedBigInteger('zammad_ticket_id')->nullable()->index();
            $table->string('zammad_ticket_number', 40)->nullable();
        });

        foreach (DB::table('work_orders')->orderBy('id')->get(['id', 'created_at']) as $row) {
            $year = $row->created_at ? substr((string) $row->created_at, 0, 4) : date('Y');
            DB::table('work_orders')->where('id', $row->id)->update(['code' => sprintf('WO-%s-%06d', $year, $row->id)]);
        }

        Schema::create('work_order_time_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->string('source', 10)->default('timer');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['work_order_id', 'ended_at']);
            $table->index(['user_id', 'ended_at']);
        });

        Schema::create('work_order_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['work_order_id', 'created_at']);
        });

        Schema::create('work_order_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_order_note_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
        });

        foreach (['work_orders.log' => 'work_orders.move_status'] as $name => $inheritFrom) {
            $permission = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $legacy = $inheritFrom ? Permission::query()->where('name', $inheritFrom)->first() : null;
            if ($legacy === null) {
                continue;
            }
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
        Schema::dropIfExists('work_order_attachments');
        Schema::dropIfExists('work_order_notes');
        Schema::dropIfExists('work_order_time_entries');
        Schema::table('work_orders', function (Blueprint $table): void {
            $table->dropColumn(['zammad_ticket_number', 'zammad_ticket_id', 'code']);
        });
        Permission::query()->where('name', 'work_orders.log')->delete();
    }
};
