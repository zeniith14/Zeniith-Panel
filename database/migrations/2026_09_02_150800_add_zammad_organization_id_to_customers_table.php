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
        Schema::table('customers', function (Blueprint $table) {
            // Id dell'Organizzazione corrispondente su Zammad (ticketing) -
            // nullable perché la sincronizzazione è un'integrazione a parte,
            // non un requisito per l'esistenza del cliente. Una volta
            // valorizzato, ZammadApiService aggiorna quell'organizzazione
            // invece di crearne una nuova ad ogni sincronizzazione.
            $table->unsignedBigInteger('zammad_organization_id')->nullable()->after('vat_number');
            $table->timestamp('zammad_synced_at')->nullable()->after('zammad_organization_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['zammad_organization_id', 'zammad_synced_at']);
        });
    }
};
