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
        if (! Schema::hasTable('work_order_operation_materials')) {
            Schema::create('work_order_operation_materials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_order_operation_template_id');
                $table->string('name');
                $table->string('quantity')->nullable();
                $table->boolean('is_required')->default(true);
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('work_order_operation_materials', function (Blueprint $table) {
            $table->foreign('work_order_operation_template_id', 'wo_om_template_fk')
                ->references('id')
                ->on('work_order_operation_templates')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_order_operation_materials');
    }
};
