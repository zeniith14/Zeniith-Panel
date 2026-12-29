<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le fatture registrate prima delle righe hanno solo un totale: restano
 * marcate legacy_unsplit, senza inventare imponibile e IVA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'legacy_unsplit')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->boolean('legacy_unsplit')->default(false);
                $table->json('billing_snapshot')->nullable();
            });

            DB::table('invoices')->update(['legacy_unsplit' => true]);
        }

        // SQLite non limita le cifre dei decimali, e ricostruire la tabella
        // cancellerebbe a cascata i pagamenti collegati.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('invoices', fn (Blueprint $table) => $table->decimal('amount', 12, 2)->change());
            Schema::table('invoice_payments', fn (Blueprint $table) => $table->decimal('amount', 12, 2)->change());
        }
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['legacy_unsplit', 'billing_snapshot']));
    }
};
