<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Branding Manager (piano "Business Insight Engine",
            // consolidamento architetturale 10/09/2026): identità grafica
            // del report per cliente, prima inesistente - ogni cliente
            // riceveva lo stesso logo/colori Zeniith. Tutti nullable: un
            // cliente senza nulla di personalizzato resta identico a oggi
            // (vedi App\Support\BrandingManager per i valori di
            // ripiego), niente da compilare subito per chi già esiste.
            $table->string('brand_display_name')->nullable();
            $table->string('brand_logo_path')->nullable();
            $table->string('brand_primary_color', 7)->nullable();
            $table->string('brand_secondary_color', 7)->nullable();
            $table->text('brand_footer_text')->nullable();
            $table->text('brand_disclaimer_text')->nullable();
            $table->string('brand_contact_phone')->nullable();
            $table->string('brand_contact_email')->nullable();
            $table->string('brand_website')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn([
                'brand_display_name', 'brand_logo_path', 'brand_primary_color', 'brand_secondary_color',
                'brand_footer_text', 'brand_disclaimer_text', 'brand_contact_phone', 'brand_contact_email', 'brand_website',
            ]);
        });
    }
};
