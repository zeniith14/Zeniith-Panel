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
            // ucm_port è per il CDR API (8443 di default, ma varia - il
            // centralino di prova risponde su 8080). L'API generale
            // (challenge/login/listAccount, usata per elencare gli
            // interni) gira su una porta DIVERSA, di solito 8089 - due
            // servizi separati sullo stesso centralino.
            $table->unsignedInteger('ucm_api_port')->nullable()->after('ucm_port');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropColumn('ucm_api_port');
        });
    }
};
