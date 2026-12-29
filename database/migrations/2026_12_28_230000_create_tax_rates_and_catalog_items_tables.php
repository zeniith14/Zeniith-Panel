<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->decimal('rate', 5, 2);
            // Motivo per cui l'IVA non si applica (N1...N7): solo con aliquota zero.
            $table->string('natura', 4)->nullable();
            // I = immediata, D = differita, S = scissione dei pagamenti.
            $table->string('esigibilita', 1)->default('I');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 30)->unique();
            $table->string('type', 20)->default('product');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 20)->default('pz');
            $table->decimal('base_price', 18, 8)->default(0);
            $table->foreignId('tax_rate_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name']);
        });

        $now = now();
        DB::table('tax_rates')->insert(array_map(fn (array $rate): array => [
            'name' => $rate[0], 'rate' => $rate[1], 'natura' => $rate[2], 'esigibilita' => 'I',
            'is_default' => $rate[3], 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], [
            ['IVA 22%', 22, null, true],
            ['IVA 10%', 10, null, false],
            ['IVA 5%', 5, null, false],
            ['IVA 4%', 4, null, false],
            ['Esente', 0, 'N4', false],
            ['Non soggetta', 0, 'N2.2', false],
        ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('tax_rates');
    }
};
