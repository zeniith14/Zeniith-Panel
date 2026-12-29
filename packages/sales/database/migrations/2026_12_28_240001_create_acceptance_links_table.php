<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acceptance_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_version_id')->constrained()->cascadeOnDelete();
            // Il token non si conserva: solo la sua impronta.
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('decision', 10)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('signer_email')->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            // Impronta del PDF che il cliente aveva davanti quando ha risposto.
            $table->string('pdf_sha256', 64)->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acceptance_links');
    }
};
