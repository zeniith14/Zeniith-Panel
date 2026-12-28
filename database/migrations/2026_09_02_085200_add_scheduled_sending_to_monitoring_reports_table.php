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
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->timestamp('scheduled_send_at')->nullable()->index()->after('sent_at');
            $table->string('scheduled_send_format', 10)->nullable()->after('scheduled_send_at');
            $table->foreignId('auto_send_authorized_by')->nullable()->after('scheduled_send_format')->constrained('users')->nullOnDelete();
            $table->timestamp('auto_send_authorized_at')->nullable()->after('auto_send_authorized_by');
            $table->text('last_send_error')->nullable()->after('auto_send_authorized_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('auto_send_authorized_by');
            $table->dropColumn([
                'scheduled_send_at',
                'scheduled_send_format',
                'auto_send_authorized_at',
                'last_send_error',
            ]);
        });
    }
};
