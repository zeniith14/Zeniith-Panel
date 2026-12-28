<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro documenti generati dal gestionale (rapporti PDF, contratti, ecc.).
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();

            $table->string('title');
            $table->enum('type', ['intervention_report', 'contract', 'invoice', 'other'])->default('other');
            $table->string('path'); // percorso relativo su storage/app (disk locale)

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
