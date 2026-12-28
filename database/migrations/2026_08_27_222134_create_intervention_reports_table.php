<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rapporto di intervento compilato dal tecnico a fine lavoro,
        // da cui viene generato il PDF stampabile per il cliente.
        Schema::create('intervention_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();

            $table->text('summary')->nullable(); // riepilogo testuale del lavoro svolto

            // Dettagli dinamici del form (checklist, materiali usati, misure...),
            // salvati come JSON per non dover irrigidire lo schema DB.
            $table->json('details')->nullable();

            // Firme e QR: campi testo (data URI base64 o codice testuale),
            // non richiedono librerie esterne di firma/QR in questa fase.
            $table->text('technician_signature')->nullable();
            $table->text('customer_signature')->nullable();
            $table->string('qr_payload')->nullable();

            $table->enum('status', ['draft', 'completed'])->default('draft');
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('intervention_reports');
    }
};
