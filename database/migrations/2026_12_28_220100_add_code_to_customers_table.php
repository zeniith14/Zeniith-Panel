<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'code')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('code', 30)->nullable()->after('id')->unique();
            });
        }

        // I clienti già presenti ricevono il codice in ordine di inserimento.
        $number = 0;
        DB::table('customers')->select('id')->orderBy('id')->chunkById(500, function ($customers) use (&$number): void {
            foreach ($customers as $customer) {
                DB::table('customers')->where('id', $customer->id)->update(['code' => sprintf('CLI-%05d', ++$number)]);
            }
        });

        DB::table('document_sequences')->insertOrIgnore([
            'entity_type' => 'customer', 'prefix' => 'CLI', 'pattern' => '{PREFIX}-{SEQ}', 'padding' => 5, 'reset_policy' => 'never',
            'next_number' => $number + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('document_sequences')->where('entity_type', 'customer')->delete();

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
