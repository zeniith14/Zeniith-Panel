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
        // Correzione (16/09/2026, code review Danea, "un record malformato
        // manda in rollback l'intera sincronizzazione, senza log per riga"):
        // SyncDaneaCustomers ora processa ogni cliente nella propria
        // transazione, così un solo record sporco (uno solo, nella pratica
        // reale) non blocca più l'aggiornamento di tutti gli altri -
        // failed_count/failed_rows registrano cosa è stato saltato e
        // perché, invece di scoprirlo solo grezzo dai log applicativi.
        Schema::table('danea_sync_runs', function (Blueprint $table) {
            $table->unsignedInteger('failed_count')->default(0)->after('archived_count');
            $table->json('failed_rows')->nullable()->after('failed_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('danea_sync_runs', function (Blueprint $table) {
            $table->dropColumn(['failed_count', 'failed_rows']);
        });
    }
};
