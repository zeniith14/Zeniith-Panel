<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('fiscal_code', 16)->nullable();
            $table->string('pec')->nullable();
            $table->string('sdi_code', 7)->nullable();
        });

        // Dati fiscali del cliente com'erano quando il documento è stato generato.
        Schema::table('document_versions', function (Blueprint $table): void {
            $table->json('billing_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('document_versions', fn (Blueprint $table) => $table->dropColumn('billing_snapshot'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['fiscal_code', 'pec', 'sdi_code']));
    }
};
