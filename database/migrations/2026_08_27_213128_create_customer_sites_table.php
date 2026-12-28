<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();

            // Gerarchia sedi (es. sede principale -> sotto-sedi/impianti collegati).
            $table->foreignId('parent_id')->nullable()
                ->constrained('customer_sites')->nullOnDelete();

            $table->string('name'); // Es. "Sede legale", "Magazzino Bari"
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('province', 2)->nullable();
            $table->string('postal_code', 10)->nullable();

            // Stato della state machine di provisioning (vedi CLAUDE.md).
            $table->enum('status', [
                'pending', 'validating', 'provisioning', 'active', 'suspended', 'released', 'error',
            ])->default('pending');

            // Banda contrattualizzata, in Mbps (dati fittizi in questa fase).
            $table->unsignedInteger('bandwidth_down_mbps')->nullable();
            $table->unsignedInteger('bandwidth_up_mbps')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sites');
    }
};
