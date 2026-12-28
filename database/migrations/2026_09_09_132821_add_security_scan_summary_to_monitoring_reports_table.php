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
            // Il calendario giorno-per-giorno del Safety Scanner (msert.exe)
            // esisteva solo nella scheda cliente interna
            // (SecurityScanDailySummaryBuilder, clients/show.blade.php) - il
            // report che arriva al cliente non diceva mai se/quando è stata
            // fatta la scansione. Stessa idea di pc_status_summary/
            // presence_summary: MAI dentro $report->html, fotografia fissa
            // ricalcolata ad ogni aggiornamento del report.
            $table->json('security_scan_summary')->nullable()->after('network_devices_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('security_scan_summary');
        });
    }
};
