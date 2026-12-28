<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ristrutturazione Work Orders in stile CRM (vedi sezione 10/11 della
 * guida): "technician_name" era solo testo libero, senza alcun legame
 * vero con un account - non bastava per un pulsante "Assegna" reale né
 * per la visibilità a cascata (chi ha assegnato cosa a chi). Aggiunge:
 *
 * - technician_id: A CHI è assegnato l'ordine (un utente vero, non un
 *   nome scritto a mano) - permette a un tecnico di vedere "i miei
 *   interventi" con un join invece di un confronto testuale sul nome.
 * - assigned_by_id: CHI lo ha assegnato - la base della visibilità a
 *   cascata: un coordinatore/PM vede solo gli ordini che ha assegnato
 *   lui stesso, non l'intero portafoglio aziendale.
 *
 * "technician_name" resta (non rimosso): gli ordini già esistenti, mai
 * assegnati a un account reale, continuano a mostrare quel testo come
 * prima - nessun backfill automatico (un nome scritto a mano non è mai
 * garantito coincidere con un utente reale, tentare un match qui
 * rischierebbe di assegnare un ordine alla persona sbagliata).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('technician_id')->nullable()->after('technician_name')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by_id')->nullable()->after('technician_id')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('technician_id');
            $table->dropConstrainedForeignId('assigned_by_id');
        });
    }
};
