<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lunch_dishes', function (Blueprint $table): void {
            $table->id();
            $table->date('served_on')->index();
            $table->string('name', 150);
            $table->string('supplier', 150)->nullable();
            $table->decimal('price', 8, 2);
            $table->time('order_by')->default('11:00');
            $table->timestamps();
        });
        Schema::create('lunch_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dish_id')->constrained('lunch_dishes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('price', 8, 2);
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->unique(['dish_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lunch_orders');
        Schema::dropIfExists('lunch_dishes');
    }
};
