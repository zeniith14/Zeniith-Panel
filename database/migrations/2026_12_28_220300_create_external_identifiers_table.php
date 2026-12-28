<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 50);
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id');
            $table->string('external_code', 191);
            // Altri dati del programma esterno che servono solo al suo plugin.
            $table->json('data')->nullable();
            $table->timestamp('synced_at')->nullable();
            // Quando il record è sparito dal programma esterno.
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'entity_type', 'external_code'], 'external_identifiers_code_unique');
            $table->unique(['provider', 'entity_type', 'entity_id'], 'external_identifiers_record_unique');
            $table->index(['entity_type', 'entity_id'], 'external_identifiers_record_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_identifiers');
    }
};
