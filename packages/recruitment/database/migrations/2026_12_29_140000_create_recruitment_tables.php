<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_positions', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('slug', 170)->unique();
            $table->string('location', 150)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();
        });
        Schema::create('job_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_position_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('email', 255);
            $table->string('phone', 60)->nullable();
            $table->text('message')->nullable();
            $table->string('stage', 20)->default('new');
            $table->unsignedTinyInteger('rating')->default(0);
            $table->text('notes')->nullable();
            $table->string('cv_disk', 40)->nullable();
            $table->string('cv_path')->nullable();
            $table->string('cv_name')->nullable();
            $table->timestamps();
            $table->index(['stage', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_positions');
    }
};
