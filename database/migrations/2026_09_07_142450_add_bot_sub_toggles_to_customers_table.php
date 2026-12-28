<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Il bot" è ora un unico interruttore (agent_monitoring_enabled) con
     * sotto-opzioni, invece di moduli scollegati tra loro - richiesto
     * esplicitamente. Presenze/ore e scansioni antivirus non avevano
     * ancora un proprio flag: di default true (comportamento invariato
     * per i clienti esistenti, che oggi le hanno sempre attive).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('presence_tracking_enabled')->default(true);
            $table->boolean('security_scan_enabled')->default(true)->after('presence_tracking_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['presence_tracking_enabled', 'security_scan_enabled']);
        });
    }
};
