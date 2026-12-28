<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flusso "Aggiungi persona al team": un root crea l'account (nome, email,
 * azioni) senza aspettare che la persona si registri da sola su /register.
 * L'account nasce con una password casuale inutilizzabile (nessuno la
 * conosce, root incluso - stesso principio già usato per i token macchina
 * dell'agente: solo l'hash finisce nel DB) e un link di invito valido 7
 * giorni per impostarne una vera. Stesso schema già adottato per il codice
 * di verifica email a 6 cifre (verification_code/-_expires_at): colonne
 * dirette su users, non una tabella a parte per un flusso così semplice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_token_hash')->nullable()->unique()->after('remember_token');
            $table->timestamp('invite_token_expires_at')->nullable()->after('invite_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['invite_token_hash', 'invite_token_expires_at']);
        });
    }
};
