<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate', 20)->unique();
            $table->string('model', 150);
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fuel', 30)->nullable();
            $table->unsignedInteger('odometer')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('fleet_deadlines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('fleet_vehicles')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->date('due_on');
            $table->unsignedSmallInteger('repeat_months')->nullable();
            $table->date('done_on')->nullable();
            $table->timestamps();
            $table->index(['done_on', 'due_on']);
        });
        Schema::create('fleet_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('fleet_vehicles')->cascadeOnDelete();
            $table->date('performed_on');
            $table->string('description', 255);
            $table->decimal('cost', 12, 2)->default(0);
            $table->unsignedInteger('odometer')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_services');
        Schema::dropIfExists('fleet_deadlines');
        Schema::dropIfExists('fleet_vehicles');
    }
};
