<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Archivia dati grezzi": invece di cancellare per sempre i MachineReport/
     * AuditReport sorgente di un mese, li zippiamo e teniamo il percorso qui
     * - cancellazione vera e propria solo quando l'utente lo decide dal
     * gestionale (mai automatica). Il report finale (content/html) non è
     * mai toccato da questa operazione: resta sempre leggibile/inviabile.
     */
    public function up(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->string('raw_data_archive_path')->nullable()->after('source_data');
            $table->timestamp('raw_data_archived_at')->nullable()->after('raw_data_archive_path');
        });
    }

    public function down(): void
    {
        Schema::table('monitoring_reports', function (Blueprint $table) {
            $table->dropColumn(['raw_data_archive_path', 'raw_data_archived_at']);
        });
    }
};
