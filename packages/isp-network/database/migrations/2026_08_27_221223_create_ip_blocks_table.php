<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blocco IP assegnato all'ISP da un upstream (es. RIPE) o riservato
        // per CGNAT/uso interno. Contiene una o più sottoreti (ip_subnets).
        Schema::create('ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // Es. "Blocco pubblico Bari"
            $table->string('cidr'); // Es. "203.0.113.0/22"
            $table->enum('type', ['public', 'cgnat', 'private'])->default('public');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_blocks');
    }
};
