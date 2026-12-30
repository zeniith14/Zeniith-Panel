<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_equipment', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('serial', 100)->nullable();
            $table->string('location', 150)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('period_days')->nullable();
            $table->date('next_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('maintenance_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('equipment_id')->nullable()->constrained('maintenance_equipment')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('kind', 20)->default('corrective');
            $table->string('stage', 20)->default('new');
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('scheduled_on')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->index(['stage', 'scheduled_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_requests');
        Schema::dropIfExists('maintenance_equipment');
    }
};
