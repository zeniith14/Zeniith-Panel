<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_skills', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });
        Schema::create('talent_user_skills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('skill_id')->constrained('talent_skills')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->timestamps();
            $table->unique(['skill_id', 'user_id']);
        });
        Schema::create('talent_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->date('due_on');
            $table->text('self_assessment')->nullable();
            $table->text('feedback')->nullable();
            $table->text('goals')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_reviews');
        Schema::dropIfExists('talent_user_skills');
        Schema::dropIfExists('talent_skills');
    }
};
