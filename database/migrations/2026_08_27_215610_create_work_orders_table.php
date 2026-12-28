<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_site_id')->constrained()->cascadeOnDelete();

            $table->string('title'); // Es. "Installazione FTTH", "Sopralluogo tecnico"
            $table->text('description')->nullable();
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end');

            $table->enum('status', ['scheduled', 'in_progress', 'completed', 'cancelled'])
                ->default('scheduled');

            $table->string('technician_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_orders');
    }
};
