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
        Schema::create('infrastructure_uplinks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infrastructure_pop_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('reference')->nullable();
            $table->unsignedInteger('capacity_mbps');
            $table->string('handoff_type')->default('ethernet');
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('infrastructure_uplinks');
    }
};
