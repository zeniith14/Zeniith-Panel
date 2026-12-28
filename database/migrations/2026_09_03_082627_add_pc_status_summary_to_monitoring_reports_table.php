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
            // Conteggi PC per stato (ok/medium/critical/nd, totale), per il
            // grafico a torta della pagina/PDF - SEPARATO da 'html' apposta:
            // 'html' passa da ReportHtmlSanitizer ad ogni salvataggio
            // dell'editor (niente <svg>/grafici sopravvivono), questo
            // campo no. La pagina/PDF lo disegna sempre da qui, un
            // tecnico non può toglierlo modificando il testo del report.
            $table->json('pc_status_summary')->nullable()->after('html');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('pc_status_summary');
        });
    }
};
