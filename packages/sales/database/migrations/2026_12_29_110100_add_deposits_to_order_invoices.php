<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_invoices', function (Blueprint $table): void {
            $table->json('deposit')->nullable();
            $table->decimal('deposit_percent', 5, 2)->nullable();
            $table->json('deducted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_invoices', function (Blueprint $table): void {
            $table->dropColumn(['deposit', 'deposit_percent', 'deducted']);
        });
    }
};
