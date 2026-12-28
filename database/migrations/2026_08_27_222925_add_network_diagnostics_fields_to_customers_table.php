<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Parametri di integrazione Zabbix/FreeRadius: TUTTI facoltativi.
        // Un cliente "base" (solo anagrafica) deve poter esistere senza
        // alcuno di questi valori: nessuna colonna qui è NOT NULL o ha un
        // vincolo di unicità che impedirebbe più clienti con valore nullo.
        Schema::table('customers', function (Blueprint $table) {
            $table->string('zabbix_url')->nullable()->after('status');
            $table->text('zabbix_auth_token')->nullable()->after('zabbix_url');
            $table->string('zabbix_host_id')->nullable()->after('zabbix_auth_token');
            $table->string('radius_username')->nullable()->after('zabbix_host_id');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['zabbix_url', 'zabbix_auth_token', 'zabbix_host_id', 'radius_username']);
        });
    }
};
