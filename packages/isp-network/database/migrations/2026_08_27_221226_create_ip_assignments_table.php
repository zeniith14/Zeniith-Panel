<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Collega una sede cliente a un indirizzo IP (statico) e/o a
        // credenziali PPPoE. ip_address_id è nullable perché una linea
        // PPPoE dinamica non ha un IP fisso assegnato in inventario.
        Schema::create('ip_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ip_address_id')->nullable()->constrained('ip_addresses')->nullOnDelete();

            $table->enum('connection_type', ['static_ip', 'pppoe', 'dhcp'])->default('pppoe');

            // Credenziali PPPoE: la password è salvata cifrata a livello di
            // Model (cast 'encrypted'), mai in chiaro nel DB o nei log.
            $table->string('pppoe_username')->nullable();
            $table->text('pppoe_password')->nullable();

            $table->enum('status', ['active', 'suspended', 'released'])->default('active');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_assignments');
    }
};
