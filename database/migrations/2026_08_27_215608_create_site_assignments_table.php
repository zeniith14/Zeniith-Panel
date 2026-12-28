<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_site_id')->constrained()->cascadeOnDelete();

            // Es. "Connessione FTTH", "IP Statico", "VoIP", "Backup 4G".
            $table->string('service_type');
            $table->string('label')->nullable(); // etichetta commerciale opzionale

            // Stessa state machine dei siti (vedi CLAUDE.md).
            $table->enum('status', [
                'pending', 'validating', 'provisioning', 'active', 'suspended', 'released', 'error',
            ])->default('pending');

            $table->timestamp('activated_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_assignments');
    }
};
