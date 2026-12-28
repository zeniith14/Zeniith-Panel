<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le fatture già presenti con un numero risultano emesse il giorno in cui sono
 * state create. Quelle senza numero tornano in bozza. Con lo stesso numero su
 * più fatture resta emessa la più vecchia: le altre tornano in bozza e il
 * numero che avevano si conserva in legacy_number.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'issued_at')) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->timestamp('issued_at')->nullable()->after('number')->index();
                $table->string('legacy_number')->nullable()->after('issued_at');
            });
        }

        DB::table('invoices')->where('number', '')->update(['number' => null]);

        $duplicates = DB::table('invoices')->whereNotNull('number')->groupBy('number')->havingRaw('count(*) > 1')->pluck('number');
        foreach ($duplicates as $number) {
            $first = DB::table('invoices')->where('number', $number)->min('id');
            DB::table('invoices')->where('number', $number)->where('id', '!=', $first)
                ->update(['legacy_number' => DB::raw('number'), 'number' => null]);
        }

        // Le annullate restano annullate: non si possono emettere di nuovo.
        DB::table('invoices')->whereNull('number')->where('status', '!=', 'cancelled')->update(['status' => 'draft']);
        DB::table('invoices')->whereNotNull('number')->whereNull('issued_at')->update(['issued_at' => DB::raw('created_at')]);

        Schema::table('invoices', function (Blueprint $table): void {
            $table->unique('number');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique(['number']);
            $table->dropIndex(['issued_at']);
            $table->dropColumn(['issued_at', 'legacy_number']);
        });
    }
};
