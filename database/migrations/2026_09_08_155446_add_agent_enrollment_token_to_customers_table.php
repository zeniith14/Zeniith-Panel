<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Auto-registrazione degli agenti: invece di registrare ogni PC a
     * mano (un token per macchina, generato dal tecnico uno per uno -
     * non scala su tanti PC distribuiti via GPO), un unico token "di
     * iscrizione" per cliente. Ogni PC, al primo avvio, si registra da
     * solo con questo token + il proprio hostname (già unico) e riceve
     * un vero token di macchina, che userà da quel momento in poi -
     * stesso comportamento di una macchina registrata a mano una volta
     * creata (revocabile, disabilitabile, ecc.).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('agent_enrollment_token')->nullable()->unique()->after('security_scan_interval_hours');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('agent_enrollment_token');
        });
    }
};
