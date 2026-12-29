<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Righe e riepiloghi IVA di qualunque documento (versione di un PDF, fattura).
 * Copiano i dati del catalogo: cambiare un prezzo non tocca lo storico.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_lines', function (Blueprint $table): void {
            $table->id();
            $table->morphs('lineable');
            $table->unsignedInteger('position');
            $table->foreignId('catalog_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 30)->nullable();
            $table->text('description');
            $table->string('unit', 20)->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 18, 8);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('net_total', 12, 2);
            $table->foreignId('tax_rate_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('tax_rate', 5, 2);
            $table->string('tax_natura', 4)->nullable();
            $table->string('tax_esigibilita', 1)->default('I');
            $table->timestamps();
        });

        Schema::create('document_tax_summaries', function (Blueprint $table): void {
            $table->id();
            $table->morphs('lineable');
            $table->decimal('tax_rate', 5, 2);
            $table->string('tax_natura', 4)->nullable();
            $table->string('tax_esigibilita', 1)->default('I');
            $table->decimal('taxable_total', 12, 2);
            $table->decimal('tax_total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_tax_summaries');
        Schema::dropIfExists('document_lines');
    }
};
