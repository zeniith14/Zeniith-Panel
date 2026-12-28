<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Ragione sociale / nominativo
            $table->string('vat_number')->nullable(); // P.IVA o Codice Fiscale
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            // Placeholder per la futura sincronizzazione Danea (integrazione in pausa).
            $table->string('danea_code')->nullable()->index();
            $table->enum('status', ['active', 'suspended', 'archived'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
