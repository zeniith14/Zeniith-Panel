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

        Schema::table('ip_blocks', function (Blueprint $table) {
            $table->index('name');
        });

        Schema::table('ip_subnets', function (Blueprint $table) {
            $table->index('cidr');
            $table->index(['ip_block_id', 'cidr']);
        });

        Schema::table('ip_addresses', function (Blueprint $table) {
            $table->index('created_at');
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

        Schema::table('ip_blocks', function (Blueprint $table) {
            $table->dropIndex(['name']);
        });

        Schema::table('ip_subnets', function (Blueprint $table) {
            $table->dropIndex(['cidr']);
            $table->dropIndex(['ip_block_id', 'cidr']);
        });

        Schema::table('ip_addresses', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
