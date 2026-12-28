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
        Schema::table('customer_sites', function (Blueprint $table) {
            // Centralino Grandstream UCM (telefonia) - TUTTI facoltativi,
            // stesso principio di zabbix_url/zabbix_host_group: una sede
            // senza questi valori non ha semplicemente la sezione
            // "Telefonia" nel report, nessun errore.
            $table->string('ucm_url')->nullable()->after('radius_username');
            $table->unsignedInteger('ucm_port')->nullable()->after('ucm_url');
            $table->string('ucm_username')->nullable()->after('ucm_port');
            $table->text('ucm_password')->nullable()->after('ucm_username');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropColumn(['ucm_url', 'ucm_port', 'ucm_username', 'ucm_password']);
        });
    }
};
