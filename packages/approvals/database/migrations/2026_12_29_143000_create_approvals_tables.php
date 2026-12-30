<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('answer', 500)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'approver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_categories');
    }
};
