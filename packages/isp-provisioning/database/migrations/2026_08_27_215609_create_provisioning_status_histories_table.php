<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provisioning_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_assignment_id')->constrained()->cascadeOnDelete();

            $table->string('from_status')->nullable(); // null = creazione iniziale
            $table->string('to_status');
            $table->text('note')->nullable();
            $table->timestamp('changed_at');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provisioning_status_histories');
    }
};
