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
        if (Schema::hasTable('infrastructure_links')) {
            return;
        }

        Schema::create('infrastructure_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_pop_id')->constrained('infrastructure_pops')->cascadeOnDelete();
            $table->foreignId('destination_pop_id')->constrained('infrastructure_pops')->cascadeOnDelete();
            $table->string('name');
            $table->string('medium')->default('fiber');
            $table->unsignedInteger('capacity_mbps');
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_pop_id', 'destination_pop_id', 'name'], 'infra_links_pops_name_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('infrastructure_links');
    }
};
