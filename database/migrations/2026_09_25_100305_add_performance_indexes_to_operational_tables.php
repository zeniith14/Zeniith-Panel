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
        Schema::table('work_orders', function (Blueprint $table) {
            $table->index(['status', 'scheduled_start']);
            $table->index(['status', 'scheduled_end']);
            $table->index(['technician_id', 'status', 'scheduled_start']);
        });

        Schema::table('customer_sites', function (Blueprint $table) {
            $table->index(['status', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'scheduled_start']);
            $table->dropIndex(['status', 'scheduled_end']);
            $table->dropIndex(['technician_id', 'status', 'scheduled_start']);
        });

        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropIndex(['status', 'updated_at']);
        });
    }
};
