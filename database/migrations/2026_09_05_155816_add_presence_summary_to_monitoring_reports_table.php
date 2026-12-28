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
            // Riepilogo + dettaglio completo di sessioni/inattività per PC,
            // per la sezione fissa "Presenze per PC" della pagina/stampa -
            // stessa idea di pc_status_summary/security_summary/
            // activity_summary: MAI dentro $report->html, con 30 PC su un
            // mese intero il dettaglio riga-per-sessione diventa centinaia
            // di righe (verificato con dati reali), troppe per il corpo che
            // il tecnico modifica.
            $table->json('presence_summary')->nullable()->after('activity_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('presence_summary');
        });
    }
};
