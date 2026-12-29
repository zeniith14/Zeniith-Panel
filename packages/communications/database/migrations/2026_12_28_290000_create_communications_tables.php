<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_webhooks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('channel', 30);
            $table->string('slug', 40)->unique();
            // Cifrato: serve in chiaro per controllare e mettere la firma.
            $table->text('secret');
            $table->string('outbound_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('communication_mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->string('address', 190)->unique();
            $table->string('host', 190);
            $table->unsignedInteger('port')->default(993);
            $table->string('encryption', 10)->default('ssl');
            $table->string('username', 190);
            $table->text('password');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 30);
            $table->string('subject', 250);
            $table->string('status', 20)->default('open');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('webhook_id')->nullable()->constrained('communication_webhooks')->nullOnDelete();
            $table->string('contact_name', 190)->nullable();
            // Email, telefono o identificativo della chat.
            $table->string('contact_address', 190)->nullable();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->boolean('is_unread')->default(false);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'last_message_at']);
            $table->index(['channel', 'contact_address']);
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 30);
            $table->string('direction', 10);
            $table->text('body');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('delivery_status', 20)->default('received');
            $table->string('delivery_error', 500)->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['conversation_messages', 'conversations', 'communication_mailboxes', 'communication_webhooks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
