<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('location', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Il saldo cambia solo insieme a un movimento; "version" protegge dalle scritture contemporanee.
        Schema::create('stock_levels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4)->default(0);
            $table->decimal('min_quantity', 14, 4)->default(0);
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();

            $table->unique(['warehouse_id', 'catalog_item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 100)->unique();
            $table->string('type', 20);
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            // Positiva; solo le rettifiche possono essere negative.
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_cost', 18, 8)->nullable();
            $table->string('reason', 255);
            $table->string('reference_type', 30)->nullable();
            $table->string('reference', 100)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['catalog_item_id', 'created_at']);
        });

        Schema::create('stock_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('serial_number', 100);
            $table->string('mac_address', 50)->nullable();
            $table->string('status', 20)->default('in_stock');
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->timestamps();

            $table->unique(['catalog_item_id', 'serial_number']);
        });

        Schema::create('stock_movement_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->cascadeOnDelete();

            $table->unique(['stock_movement_id', 'stock_unit_id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_movement_units', 'stock_units', 'stock_movements', 'stock_levels', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
