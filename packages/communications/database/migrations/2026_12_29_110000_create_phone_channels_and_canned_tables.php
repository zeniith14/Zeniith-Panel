<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_calls', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 191)->nullable()->unique();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 12)->default('inbound'); // inbound | outbound
            $table->string('status', 20)->default('answered'); // answered | missed | busy | voicemail
            $table->string('phone', 60);
            $table->string('contact_name', 190)->nullable();
            $table->string('extension', 30)->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamp('started_at');
            $table->text('notes')->nullable();
            $table->string('recording_url', 500)->nullable();
            $table->boolean('follow_up_done')->default(false);
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->timestamps();

            $table->index(['started_at', 'direction']);
            $table->index(['status', 'follow_up_done']);
            $table->index('phone');
        });

        Schema::create('communication_canned_responses', function (Blueprint $table): void {
            $table->id();
            $table->string('shortcut', 50)->unique();
            $table->string('title', 120);
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('communication_team_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 90)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_private')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('communication_team_channel_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_id')->constrained('communication_team_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->timestamps();

            $table->unique(['channel_id', 'user_id']);
        });

        Schema::create('communication_team_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('channel_id')->constrained('communication_team_channels')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['channel_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach ([
            'communication_team_messages',
            'communication_team_channel_members',
            'communication_team_channels',
            'communication_canned_responses',
            'communication_calls',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
