<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_message_templates', function (Blueprint $table) {
            $table->id();
            // Chiave stabile del "posto" nel report (es.
            // "executive_summary.general_status", "scorecard.coverage.medium",
            // "needs_attention.critical_pcs") - vedi
            // App\Support\ReportMessageDefaults per l'elenco completo con i
            // testi di partenza. Non punta a un cliente: i template sono
            // globali per la piattaforma (per lingua), non per singolo cliente.
            $table->string('key');
            // 'it' di default - la struttura è già pronta per altre lingue
            // (richiesto esplicitamente), anche se oggi il gestionale ne usa
            // solo una.
            $table->string('locale', 8)->default('it');
            // Testo con segnaposto {placeholder} (es. "La copertura è pari
            // al {coverage}%.") - il codice decide SOLO quale messaggio
            // mostrare e quali variabili sostituire, mai il testo stesso.
            $table->text('content');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['key', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_message_templates');
    }
};
