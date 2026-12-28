<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nome esplicito: quello generato da Laravel supera i 64 caratteri
     * consentiti da MySQL per gli identificatori.
     */
    private const INDEX = 'prov_status_hist_assignment_changed_at_idx';

    /**
     * Idempotente: su MySQL il DDL non è transazionale, quindi un tentativo
     * precedente fallito può aver già creato colonna e chiave esterna.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('provisioning_status_histories', 'changed_by_id')) {
            Schema::table('provisioning_status_histories', function (Blueprint $table) {
                $table->foreignId('changed_by_id')->nullable()->after('note')
                    ->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasIndex('provisioning_status_histories', self::INDEX)) {
            Schema::table('provisioning_status_histories', function (Blueprint $table) {
                $table->index(['site_assignment_id', 'changed_at'], self::INDEX);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('provisioning_status_histories', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
            $table->dropConstrainedForeignId('changed_by_id');
        });
    }
};
