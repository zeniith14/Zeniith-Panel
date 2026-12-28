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
        Schema::create('ucm_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_site_id')->constrained()->cascadeOnDelete();
            $table->string('extension');
            // Nome libero, non un utente del gestionale: il dipendente al
            // telefono non ha (quasi mai) un account qui dentro.
            $table->string('employee_name');
            $table->timestamps();

            $table->unique(['customer_site_id', 'extension']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ucm_extensions');
    }
};
