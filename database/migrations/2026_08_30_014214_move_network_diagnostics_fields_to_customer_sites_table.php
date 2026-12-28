<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * I parametri di rete (Zabbix/RADIUS) erano sul cliente, quindi un solo
     * gruppo Zabbix per TUTTE le sue sedi. Un cliente con più sedi (uffici
     * diversi, reti diverse) ha bisogno di un gruppo host Zabbix e di una
     * username RADIUS per SEDE - i PC monitorati sono fisicamente in un
     * luogo, non "del cliente" in astratto. Spostiamo questi campi da
     * customers a customer_sites (tutti facoltativi, come prima).
     *
     * "zabbix_host_id" diventa "zabbix_host_group": lo stesso valore serve
     * sia alla pagina di diagnostica nel gestionale sia al bot Audit
     * Centralizzato, che lavora per gruppi di host, non per singolo host.
     */
    public function up(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->string('zabbix_url')->nullable()->after('geocoded_at');
            $table->text('zabbix_auth_token')->nullable()->after('zabbix_url');
            $table->string('zabbix_host_group')->nullable()->after('zabbix_auth_token');
            $table->string('radius_username')->nullable()->after('zabbix_host_group');
        });

        // Best-effort: se un cliente aveva già dei parametri configurati e ha
        // una sola sede, li portiamo lì invece di perderli silenziosamente.
        // Con più sedi non c'è un modo corretto di indovinare quale sede
        // fosse quella monitorata: in quel caso restano da configurare a mano.
        DB::table('customers')
            ->whereNotNull('zabbix_url')
            ->orWhereNotNull('zabbix_host_id')
            ->orWhereNotNull('radius_username')
            ->get(['id', 'zabbix_url', 'zabbix_auth_token', 'zabbix_host_id', 'radius_username'])
            ->each(function (object $customer): void {
                $siteIds = DB::table('customer_sites')->where('customer_id', $customer->id)->pluck('id');

                if ($siteIds->count() !== 1) {
                    return;
                }

                DB::table('customer_sites')->where('id', $siteIds->first())->update([
                    'zabbix_url' => $customer->zabbix_url,
                    'zabbix_auth_token' => $customer->zabbix_auth_token,
                    'zabbix_host_group' => $customer->zabbix_host_id,
                    'radius_username' => $customer->radius_username,
                ]);
            });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['zabbix_url', 'zabbix_auth_token', 'zabbix_host_id', 'radius_username']);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('zabbix_url')->nullable()->after('status');
            $table->text('zabbix_auth_token')->nullable()->after('zabbix_url');
            $table->string('zabbix_host_id')->nullable()->after('zabbix_auth_token');
            $table->string('radius_username')->nullable()->after('zabbix_host_id');
        });

        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropColumn(['zabbix_url', 'zabbix_auth_token', 'zabbix_host_group', 'radius_username']);
        });
    }
};
