<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->nullable();
            $table->string('url')->nullable();
            $table->string('model', 150)->nullable();
            $table->text('api_key')->nullable();
            $table->unsignedSmallInteger('timeout')->default(180);
            $table->text('instructions')->nullable();
            // Servizio esterno per cui è stato accettato l'invio dei dati.
            $table->string('consented_destination')->nullable();
            $table->foreignId('consented_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('consented_at')->nullable();
            $table->timestamps();
        });

        // Chi ha chiesto cosa: mai il testo inviato o ricevuto.
        Schema::create('ai_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 60);
            $table->string('provider', 30);
            $table->string('model', 150);
            $table->boolean('external');
            $table->nullableMorphs('record');
            $table->unsignedInteger('characters');
            $table->boolean('succeeded');
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');
        Schema::dropIfExists('ai_settings');
    }
};
