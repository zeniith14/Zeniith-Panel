<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->cascadeOnDelete();
            // Vuoto = prezzo base della voce, con il solo sconto.
            $table->decimal('price', 18, 8)->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['price_list_id', 'catalog_item_id']);
        });

        Schema::create('customer_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Un cliente sta al massimo in un gruppo e ha al massimo un listino proprio.
        Schema::create('customer_sales_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sales_settings');
        Schema::dropIfExists('customer_groups');
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
    }
};
