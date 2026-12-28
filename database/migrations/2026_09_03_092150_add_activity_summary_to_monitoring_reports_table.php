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
            // Distribuzione dei PC per fascia di media oraria giornaliera
            // stimata, per il grafico (a barre) fisso della pagina/PDF -
            // stessa idea di pc_status_summary/security_summary.
            $table->json('activity_summary')->nullable()->after('security_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('activity_summary');
        });
    }
};
