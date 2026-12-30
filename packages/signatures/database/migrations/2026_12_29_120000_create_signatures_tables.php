<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signature_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('message')->nullable();
            $table->string('status', 25)->default('pending')->index();
            $table->string('signing_order', 15)->default('parallel'); // parallel | sequential
            $table->string('original_sha256', 64)->nullable();
            $table->foreignId('certificate_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('signature_signers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('signature_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(1);
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('role_label', 80)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 20)->default('pending')->index(); // pending | signed | declined
            $table->string('signature_type', 20)->nullable(); // drawn | typed
            $table->longText('signature_data')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->text('decline_reason')->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->string('signer_user_agent', 500)->nullable();
            $table->text('consent_text')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['signature_request_id', 'position']);
        });

        Schema::create('signature_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('signature_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('signature_signer_id')->nullable()->constrained('signature_signers')->nullOnDelete();
            $table->string('event', 30);
            $table->string('actor', 190);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_events');
        Schema::dropIfExists('signature_signers');
        Schema::dropIfExists('signature_requests');
    }
};
