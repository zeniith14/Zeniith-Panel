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
        Schema::create('danea_customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('danea_contact_key', 100);
            $table->string('name')->nullable();
            $table->boolean('is_admin_reference')->default(false);
            $table->string('phone', 50)->nullable();
            $table->string('mobile', 50)->nullable();
            $table->string('fax', 50)->nullable();
            $table->string('email')->nullable();
            $table->string('pec')->nullable();
            $table->text('notes')->nullable();
            $table->json('danea_data');
            $table->timestamp('source_synced_at');
            $table->timestamps();

            $table->unique(['customer_id', 'danea_contact_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('danea_customer_contacts');
    }
};
