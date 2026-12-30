<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_item_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('average_cost', 18, 8);
            $table->timestamps();
        });

        // Si parte dalla media dei carichi già registrati con un costo.
        $now = now();
        DB::table('stock_movements')->where('type', 'in')->whereNotNull('unit_cost')
            ->selectRaw('catalog_item_id, sum(quantity * unit_cost) / sum(quantity) as average_cost')
            ->groupBy('catalog_item_id')->orderBy('catalog_item_id')->get()
            ->each(fn (object $row) => DB::table('stock_item_costs')->insert([
                'catalog_item_id' => $row->catalog_item_id, 'average_cost' => round((float) $row->average_cost, 8),
                'created_at' => $now, 'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_item_costs');
    }
};
