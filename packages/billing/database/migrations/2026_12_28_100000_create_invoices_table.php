<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('number')->nullable();
            $table->string('description');
            $table->decimal('amount', 10, 2);
            $table->date('due_date')->nullable();
            // unpaid -> paid (o cancelled). "overdue" non è uno stato persistito
            // a parte: è calcolato a runtime (unpaid + due_date passata), vedi
            // Invoice::isOverdue(). Evita un job schedulato solo per aggiornare
            // una colonna che si può dedurre al volo.
            $table->string('status')->default('unpaid');
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('due_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
