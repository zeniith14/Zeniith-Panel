<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 100)->unique();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->date('delivered_on');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_delivery_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_line_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 4);
        });

        // invoice_id senza chiave esterna: la tabella delle fatture è di un altro plugin.
        Schema::create('sales_order_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('invoice_id')->unique();
            $table->timestamps();
        });

        Schema::create('sales_order_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_order_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 4);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_invoice_lines');
        Schema::dropIfExists('sales_order_invoices');
        Schema::dropIfExists('sales_delivery_lines');
        Schema::dropIfExists('sales_deliveries');
    }
};
