<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gerarchia delle azioni in stile Discord (sezione 11 della guida): un
 * numero più alto = più autorità. Riordinabile trascinando le azioni nella
 * pagina "Azioni e permessi" (Admin\RolesController::reorder()), mai nel
 * codice - root resta sempre in cima a prescindere (vedi
 * User::highestRolePosition()). Usata dalla visibilità a cascata degli
 * ordini di lavoro: chi ha un'azione con posizione più alta vede anche il
 * lavoro di chi ha un'azione con posizione più bassa.
 *
 * Default 0 per tutte le azioni esistenti: nessuna gerarchia finché un root
 * non la configura esplicitamente dalla UI - stesso principio già usato
 * altrove nel progetto (un comportamento nuovo non cambia nulla finché
 * qualcuno non lo attiva apposta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->integer('position')->default(0)->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
