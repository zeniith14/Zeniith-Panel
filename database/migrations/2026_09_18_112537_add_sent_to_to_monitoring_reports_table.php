<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            // Chi ha ricevuto davvero QUESTO invio (richiesto
            // esplicitamente, 18/09/2026: la scelta dei destinatari - email
            // principale + eventuali aggiuntive selezionate - si fa al
            // momento dell'invio, quindi va registrata per mostrarla dopo,
            // non ricostruita a posteriori da customer->email che può
            // cambiare o non essere stato incluso in quell'invio.
            $table->text('sent_to')->nullable()->after('sent_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn('sent_to');
        });
    }
};
