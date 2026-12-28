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
        // Colonna già presente sui database reali già migrati (creata da
        // una migrazione del vecchio Business Insight Engine, rimossa dal
        // repository nel commit 9404123 insieme al resto di quel sistema)
        // ma mai ricreata dopo la rimozione - un `migrate:fresh`
        // (installazione nuova, test) non la creava più, pur essendo
        // ancora usata dalla scheda cliente ("Email disponibili per il
        // report") e ora anche dalla selezione dei destinatari al
        // momento dell'invio di un report. La guardia evita di fallire
        // sui database reali dove la colonna esiste ancora fisicamente.
        if (Schema::hasColumn('customers', 'audit_recipients')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table) {
            $table->text('audit_recipients')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('audit_recipients');
        });
    }
};
