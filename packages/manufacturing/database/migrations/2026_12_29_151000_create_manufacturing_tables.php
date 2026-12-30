<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_boms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 4)->default(1);
            $table->text('operations')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('manufacturing_bom_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bom_id')->constrained('manufacturing_boms')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->timestamps();
            $table->unique(['bom_id', 'catalog_item_id']);
        });
        Schema::create('manufacturing_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('bom_id')->constrained('manufacturing_boms')->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->string('status', 20)->default('draft');
            $table->date('planned_on')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'planned_on']);
        });
        Schema::create('manufacturing_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_id')->constrained('manufacturing_orders')->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 16, 4);
            $table->timestamps();
        });
        Schema::create('manufacturing_order_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_id')->constrained('manufacturing_orders')->cascadeOnDelete();
            $table->string('name', 200);
            $table->foreignId('done_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturing_order_steps');
        Schema::dropIfExists('manufacturing_order_lines');
        Schema::dropIfExists('manufacturing_orders');
        Schema::dropIfExists('manufacturing_bom_lines');
        Schema::dropIfExists('manufacturing_boms');
    }
};
