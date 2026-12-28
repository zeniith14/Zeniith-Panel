<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Codice di attivazione a 6 cifre inviato via email in fase di
            // registrazione (al posto del link "clicca qui" di default).
            $table->string('verification_code', 6)->nullable()->after('email_verified_at');
            $table->timestamp('verification_code_expires_at')->nullable()->after('verification_code');

            // Distinzione dei permessi: un Admin vede/fa tutto, un Tecnico
            // vede solo la parte operativa (calendario interventi, rapporti,
            // anagrafica clienti in sola lettura).
            $table->enum('role', ['admin', 'tecnico'])->default('tecnico')->after('verification_code_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['verification_code', 'verification_code_expires_at', 'role']);
        });
    }
};
