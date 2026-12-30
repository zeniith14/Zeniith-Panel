<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->string('description', 1000)->nullable();
            $table->string('location', 200)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            // Giorni ISO (1 = lunedì) e fascia oraria in cui si può prenotare.
            $table->json('working_days');
            $table->string('work_start', 5)->default('09:00');
            $table->string('work_end', 5)->default('18:00');
            $table->unsignedSmallInteger('min_notice_hours')->default(12);
            $table->unsignedSmallInteger('max_days_ahead')->default(30);
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('appointment_type_user', function (Blueprint $table): void {
            $table->foreignId('appointment_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['appointment_type_id', 'user_id']);
        });

        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name', 150);
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 60)->nullable();
            // Ora dell'orologio, come la pianificazione degli ordini di lavoro.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('confirmed');
            $table->string('notes', 1000)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        foreach (['appointments', 'appointment_type_user', 'appointment_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
