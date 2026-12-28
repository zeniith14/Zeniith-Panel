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
            // Fase 3 "Nuovi controlli PC" (15/09/2026, richiesto
            // esplicitamente: ore medie di accensione + spegnimenti
            // anomali, dati orientati al DISPOSITIVO non alla persona).
            // Stessa idea di pc_status_summary/presence_summary: MAI
            // dentro $report->html, fotografia fissa ricalcolata ad ogni
            // aggiornamento del report - vedi DeviceUptimeAnalyzer.
            $table->json('device_uptime_summary')->nullable()->after('security_scan_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('device_uptime_summary');
        });
    }
};
