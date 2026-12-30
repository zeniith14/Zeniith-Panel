<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name')->nullable();
            $table->string('vat_number', 20)->nullable();
            $table->string('fiscal_code', 20)->nullable();
            $table->string('tax_regime', 10)->default('RF01');
            $table->string('address')->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 4)->nullable();
            $table->string('country', 2)->default('IT');
            $table->string('email')->nullable();
            $table->string('pec')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('iban', 34)->nullable();
            $table->string('bank_name')->nullable();
            $table->unsignedSmallInteger('default_payment_terms_days')->default(30);
            $table->string('default_payment_method', 10)->default('MP05');
            $table->text('footer_notes')->nullable();
            $table->string('sdi_transmitter_country', 2)->default('IT');
            $table->string('sdi_transmitter_code', 28)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
    }
};
