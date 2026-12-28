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
            $table->foreignId('work_order_operation_template_id')->nullable()->after('customer_site_id')->constrained()->nullOnDelete();
            $table->string('field_status', 40)->default('assigned')->after('status');
            $table->string('destination')->nullable();
            $table->timestamp('taken_over_at')->nullable();
            $table->timestamp('departed_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('operation_started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('operation_closed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_order_operation_template_id');
            $table->dropColumn(['field_status', 'destination', 'taken_over_at', 'departed_at', 'arrived_at', 'operation_started_at', 'paused_at', 'operation_closed_at']);
        });
    }
};
