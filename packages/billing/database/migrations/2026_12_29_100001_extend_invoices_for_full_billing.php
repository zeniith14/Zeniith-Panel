<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('document_type', 20)->default('invoice')->after('customer_id')->index();
            $table->foreignId('credit_for_invoice_id')->nullable()->after('document_type')->constrained('invoices')->nullOnDelete();
            $table->string('payment_method_code', 10)->default('MP05')->after('due_date');
            $table->text('notes')->nullable()->after('description');
            $table->timestamp('sent_at')->nullable()->after('paid_at');
            $table->string('sent_to')->nullable()->after('sent_at');
            $table->timestamp('reminder_sent_at')->nullable()->after('sent_to');
            $table->unsignedSmallInteger('reminder_count')->default(0)->after('reminder_sent_at');
            $table->string('sdi_status', 20)->default('not_sent')->after('reminder_count')->index();
            $table->string('sdi_transmission_id', 20)->nullable()->after('sdi_status');
            $table->timestamp('sdi_generated_at')->nullable()->after('sdi_transmission_id');
        });

        Schema::create('invoice_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['invoice_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_installments');

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('credit_for_invoice_id');
            $table->dropIndex(['document_type']);
            $table->dropIndex(['sdi_status']);
            $table->dropColumn([
                'document_type',
                'payment_method_code',
                'notes',
                'sent_at',
                'sent_to',
                'reminder_sent_at',
                'reminder_count',
                'sdi_status',
                'sdi_transmission_id',
                'sdi_generated_at',
            ]);
        });
    }
};
