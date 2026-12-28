<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bug reale trovato in code review il 14/09/2026: customers.danea_code
     * aveva solo un indice, non un vincolo unique - SyncDaneaCustomers::
     * execute() fa firstOrNew()+save() dentro una transazione, ma questo
     * NON è atomico. Due sincronizzazioni concorrenti per lo stesso cliente
     * nuovo (es. lo script Python che rilancia dopo un timeout mentre la
     * prima richiesta sta ancora processando) potevano entrambe non trovare
     * il cliente esistente e crearne due con lo stesso danea_code. Un indice
     * unique permette comunque più NULL (clienti non ancora sincronizzati da
     * Danea), blocca solo i doppioni veri.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unique('danea_code');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['danea_code']);
        });
    }
};
