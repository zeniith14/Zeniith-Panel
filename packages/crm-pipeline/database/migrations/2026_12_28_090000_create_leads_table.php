<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            // Da dove arriva il lead (passaparola, sito, chiamata a freddo,
            // fiera, ...) - testo libero, non un enum: l'elenco delle fonti
            // cambia nel tempo, non vogliamo una migrazione per aggiungerne
            // una nuova.
            $table->string('source')->nullable();
            // nuovo -> qualificato -> proposta -> vinto/perso. "vinto" e
            // "perso" sono stati finali: una volta lì il lead non si sposta
            // più (se vinto, viene convertito in cliente - vedi customer_id).
            $table->string('stage')->default('new');
            $table->timestamp('stage_changed_at')->nullable();
            $table->decimal('estimated_value', 10, 2)->nullable();
            $table->date('expected_close_date')->nullable();
            $table->text('notes')->nullable();
            $table->text('lost_reason')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            // Valorizzato solo alla conversione (stage=won): il lead resta
            // in archivio con il collegamento al cliente creato, non viene
            // mai cancellato.
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->index('stage');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
