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
            // Canale SEPARATO da last_send_error (richiesto esplicitamente,
            // 10/09/2026): l'invio e l'archiviazione nelle Cartelle sono
            // due eventi distinti - un'email consegnata con successo non
            // deve mai risultare come "invio fallito" solo perché
            // l'archiviazione successiva ha avuto un problema. Null quando
            // l'ultima archiviazione (o l'ultimo invio, che la ritenta) è
            // andata a buon fine.
            $table->text('archive_error')->nullable()->after('last_send_error');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('archive_error');
        });
    }
};
