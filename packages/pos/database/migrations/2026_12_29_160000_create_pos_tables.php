<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_registers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->boolean('has_tables')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('pos_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('register_id')->constrained('pos_registers')->restrictOnDelete();
            $table->foreignId('opened_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('pos_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_id')->constrained('pos_sessions')->restrictOnDelete();
            $table->string('number', 40)->nullable()->unique();
            $table->string('table_name', 50)->nullable();
            $table->string('status', 10)->default('open');
            $table->json('lines');
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->string('payment', 10)->nullable();
            $table->decimal('received', 12, 2)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
            $table->index(['session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_registers');
    }
};
