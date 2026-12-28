<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Il vecchio sistema aveva solo due ruoli fissi (admin/tecnico), che
     * decidevano da soli tutto quello che un utente poteva fare. Ora resta
     * un solo ruolo fisso: 'root' (il superutente, bypassa ogni controllo
     * di permesso - vedi AppServiceProvider::boot(), Gate::before). Tutti
     * gli altri utenti sono 'user' semplice, e ciò che possono
     * vedere/creare/modificare/eliminare dipende dalle "azioni" (i ruoli
     * spatie/laravel-permission creati da un root in Gestione utenti), non
     * più da questa colonna.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role_new')->default('user')->after('role');
        });

        DB::table('users')->where('role', 'admin')->update(['role_new' => 'root']);
        DB::table('users')->where('role', 'tecnico')->update(['role_new' => 'user']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('role_new', 'role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role_old')->default('tecnico')->after('role');
        });

        DB::table('users')->where('role', 'root')->update(['role_old' => 'admin']);
        DB::table('users')->where('role', 'user')->update(['role_old' => 'tecnico']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('role_old', 'role');
        });
    }
};
