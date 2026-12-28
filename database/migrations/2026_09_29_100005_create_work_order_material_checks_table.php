<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('work_order_material_checks')) {
            Schema::create('work_order_material_checks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('work_order_operation_material_id');
                $table->foreignId('checked_by_id')->nullable();
                $table->timestamp('checked_at')->nullable();
                $table->timestamps();
                $table->unique(['work_order_id', 'work_order_operation_material_id'], 'work_order_material_check_unique');
            });
        }

        Schema::table('work_order_material_checks', function (Blueprint $table) {
            $table->foreign('work_order_operation_material_id', 'wo_mc_material_fk')
                ->references('id')
                ->on('work_order_operation_materials')
                ->cascadeOnDelete();
            $table->foreign('checked_by_id', 'wo_mc_checked_by_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_order_material_checks');
    }
};
