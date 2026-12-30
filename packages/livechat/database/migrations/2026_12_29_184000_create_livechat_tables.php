<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livechat_chats', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('visitor_name', 150);
            $table->string('visitor_email', 255)->nullable();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
            $table->index(['closed_at', 'updated_at']);
        });
        Schema::create('livechat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_id')->constrained('livechat_chats')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('body', 2000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livechat_messages');
        Schema::dropIfExists('livechat_chats');
    }
};
