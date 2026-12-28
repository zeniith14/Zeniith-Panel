<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Inventario dei singoli indirizzi IP appartenenti a una sottorete.
        Schema::create('ip_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_subnet_id')->constrained('ip_subnets')->cascadeOnDelete();

            $table->string('address'); // Es. "203.0.113.34"
            $table->enum('type', ['customer', 'infrastructure', 'gateway', 'reserved'])->default('customer');
            $table->enum('status', ['free', 'assigned', 'reserved'])->default('free');
            $table->timestamps();

            $table->unique(['ip_subnet_id', 'address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_addresses');
    }
};
