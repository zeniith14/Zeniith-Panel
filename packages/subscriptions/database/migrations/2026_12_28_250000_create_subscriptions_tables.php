<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 100)->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('status', 20)->default('active');
            $table->string('period', 20);
            $table->date('start_date');
            $table->date('next_billing_date');
            $table->unsignedSmallInteger('billing_anchor_day');
            $table->date('end_date')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->boolean('auto_issue')->default(false);
            $table->unsignedSmallInteger('payment_days')->default(30);
            $table->unsignedSmallInteger('notice_days')->default(30);
            $table->date('expiry_notified_for')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'next_billing_date']);
        });

        Schema::create('subscription_renewals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('net_total', 12, 2);
            $table->decimal('gross_total', 12, 2);
            // Senza vincolo: la tabella delle fatture esiste solo con il plugin di fatturazione.
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->timestamps();

            // Un periodo si rinnova una volta sola, anche se il comando parte due volte.
            $table->unique(['subscription_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_renewals');
        Schema::dropIfExists('subscriptions');
    }
};
