<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bom_id')->constrained('manufacturing_boms')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('reason')->nullable();
            $table->json('lines');
            $table->text('operations')->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_changes');
    }
};
