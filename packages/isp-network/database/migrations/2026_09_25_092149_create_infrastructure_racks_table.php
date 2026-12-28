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
        Schema::create('infrastructure_racks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infrastructure_pop_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedTinyInteger('units_total')->default(42);
            $table->unsignedTinyInteger('units_used')->default(0);
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['infrastructure_pop_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('infrastructure_racks');
    }
};
