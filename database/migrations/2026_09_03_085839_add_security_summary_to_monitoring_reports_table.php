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
            // Problemi attivi/avvisi SSL/errori SSL dall'ultimo AuditReport
            // del periodo, per il grafico fisso di sicurezza/rete - stessa
            // idea di pc_status_summary: campo separato da 'html', mai
            // toccato dall'editor.
            $table->json('security_summary')->nullable()->after('pc_status_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('security_summary');
        });
    }
};
