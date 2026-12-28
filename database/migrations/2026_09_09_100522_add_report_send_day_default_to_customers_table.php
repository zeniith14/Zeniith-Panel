<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solo per precompilare il campo "Giorno del mese" quando si approva un
     * report (resta comunque da riautorizzare ogni mese, per scelta
     * esplicita - questo non lo automatizza, evita solo di dover scrivere
     * lo stesso numero ogni volta per lo stesso cliente).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedTinyInteger('report_send_day_default')->nullable()->after('audit_recipients');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('report_send_day_default');
        });
    }
};
