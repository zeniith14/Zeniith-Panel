<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('description')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });
        Schema::create('shop_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('name', 150);
            $table->string('email', 255);
            $table->string('phone', 60)->nullable();
            $table->string('address', 500);
            $table->string('payment', 20);
            $table->json('lines');
            $table->decimal('total', 12, 2);
            $table->string('status', 20)->default('new');
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('shop_products');
    }
};
