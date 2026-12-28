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
            // Elenco degli apparati di rete (switch/AP/firewall/router) per
            // la sezione fissa "Apparati di rete" della pagina di gestione
            // - stessa idea di security_summary/presence_summary: MAI
            // dentro $report->html, tolta da lì su richiesta esplicita
            // (dato tecnico utile a chi gestisce il cliente, non da
            // mandare nel report che il cliente riceve).
            $table->json('network_devices_summary')->nullable()->after('presence_summary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('network_devices_summary');
        });
    }
};
