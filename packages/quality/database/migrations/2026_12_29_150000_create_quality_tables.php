<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quality_points', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('catalog_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('quality_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quality_point_id')->constrained()->restrictOnDelete();
            $table->string('reference', 60);
            $table->string('result', 10)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('checked_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['reference', 'quality_point_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_checks');
        Schema::dropIfExists('quality_points');
    }
};
