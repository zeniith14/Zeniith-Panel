<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Singolo apparato fisico in inventario (magazzino o installato).
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_profile_id')->constrained('asset_profiles')->cascadeOnDelete();

            $table->string('serial_number')->unique();
            $table->string('mac_address')->nullable();
            $table->enum('status', ['in_stock', 'deployed', 'maintenance', 'retired'])->default('in_stock');
            $table->date('purchased_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};
