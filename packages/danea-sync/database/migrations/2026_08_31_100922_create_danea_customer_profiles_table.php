<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('danea_customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained()->cascadeOnDelete();
            $table->integer('danea_internal_id')->index();
            $table->string('danea_code', 50)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('postal_code', 50)->nullable();
            $table->string('city')->nullable();
            $table->string('province', 50)->nullable();
            $table->string('region')->nullable();
            $table->string('country')->nullable();
            $table->string('contact', 50)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('fax', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('pec')->nullable();
            $table->string('fiscal_code', 50)->nullable();
            $table->string('vat_number', 50)->nullable();
            $table->boolean('is_customer')->default(true);
            $table->boolean('is_supplier')->default(false);
            $table->string('default_discounts', 50)->nullable();
            $table->string('default_price_list_id', 50)->nullable();
            $table->string('default_payment')->nullable();
            $table->string('default_bank_details')->nullable();
            $table->string('default_company_bank')->nullable();
            $table->string('sdd_collection_type', 50)->nullable();
            $table->date('sdd_mandate_date')->nullable();
            $table->decimal('credit_limit', 18, 4)->nullable();
            $table->string('default_agent')->nullable();
            $table->boolean('default_withholding_tax')->default(false);
            $table->boolean('send_documents_by_email')->default(false);
            $table->string('default_vat_code', 50)->nullable();
            $table->string('declaration_of_intent_code', 50)->nullable();
            $table->date('declaration_of_intent_date')->nullable();
            $table->string('default_account')->nullable();
            $table->string('default_shipping_terms')->nullable();
            $table->string('default_carrier')->nullable();
            $table->string('default_notes')->nullable();
            $table->string('new_document_warning')->nullable();
            $table->string('website')->nullable();
            $table->string('web_login')->nullable();
            $table->string('extra1')->nullable();
            $table->string('extra2')->nullable();
            $table->string('extra3')->nullable();
            $table->string('extra4')->nullable();
            $table->string('extra5')->nullable();
            $table->string('extra6')->nullable();
            $table->text('notes')->nullable();
            $table->string('loyalty_card_code', 50)->nullable();
            $table->integer('loyalty_start_points')->nullable();
            $table->integer('loyalty_earned_points')->nullable();
            $table->integer('loyalty_redeemed_points')->nullable();
            $table->boolean('temporary_deleted')->default(false);
            $table->string('e_invoice_office_code')->nullable();
            $table->string('e_invoice_admin_reference', 20)->nullable();
            $table->timestamp('source_synced_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('danea_customer_profiles');
    }
};
