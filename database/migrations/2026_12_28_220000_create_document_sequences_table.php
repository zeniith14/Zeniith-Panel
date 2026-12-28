<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una riga per numerazione. Il contatore sta qui e non in una tabella
        // a parte: bloccare la riga basta a mettere in fila le richieste.
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 50)->unique();
            $table->string('prefix', 10)->default('');
            $table->string('pattern', 60);
            $table->unsignedTinyInteger('padding');
            $table->string('reset_policy', 10);
            $table->unsignedBigInteger('next_number')->default(1);
            // Anno (e mese, se riparte ogni mese) a cui appartiene il contatore.
            $table->unsignedSmallInteger('last_reset_year')->nullable();
            $table->unsignedTinyInteger('last_reset_month')->nullable();
            // Falso: i codici assegnati non si possono cambiare a mano.
            $table->boolean('is_editable')->default(true);
            $table->string('last_code', 60)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
