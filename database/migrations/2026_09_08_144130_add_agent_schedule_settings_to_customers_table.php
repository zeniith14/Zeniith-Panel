<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Il tecnico ha sempre il potere di decidere" (richiesto esplicitamente):
     * ogni quante ore il bot raccoglie CPU/RAM/disco/presenze (oggi fisso a
     * 3 ore, vedi Machine::FULL_CHECK_INTERVAL_HOURS) e ogni quante ore fa
     * la scansione di sicurezza (oggi fissa a 24h/1 volta al giorno) diventano
     * configurabili per cliente, invece di valori uguali per tutti.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedSmallInteger('data_collection_interval_hours')->default(3)->after('security_scan_enabled');
            $table->unsignedSmallInteger('security_scan_interval_hours')->default(24)->after('data_collection_interval_hours');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['data_collection_interval_hours', 'security_scan_interval_hours']);
        });
    }
};
