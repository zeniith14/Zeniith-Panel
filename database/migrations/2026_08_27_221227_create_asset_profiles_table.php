<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogo tipologie di apparato (es. "MikroTik hAP ac2" categoria router).
        Schema::create('asset_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('brand'); // Es. "MikroTik", "Ubiquiti", "Nokia"
            $table->string('model'); // Es. "hAP ac2", "LiteBeam 5AC"
            $table->enum('category', ['router', 'ont', 'antenna', 'switch', 'access_point', 'modem']);
            $table->json('specs')->nullable(); // Dati tecnici liberi (es. banda, porte)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_profiles');
    }
};
