<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('serial', 100)->nullable();
            $table->decimal('daily_price', 12, 2);
            $table->decimal('deposit', 12, 2)->default(0);
            $table->foreignId('tax_rate_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('rentals', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('asset_id')->constrained('rental_assets')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('delivered_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('status', 20)->default('reserved');
            $table->decimal('daily_price', 12, 2);
            $table->string('notes', 1000)->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->timestamps();
            $table->index(['asset_id', 'status', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
        Schema::dropIfExists('rental_assets');
    }
};
