<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('documents', 'number')) {
            Schema::table('documents', function (Blueprint $table): void {
                $table->string('number', 30)->nullable()->after('id')->unique();
                // Da quando il numero non si cambia più (es. inviato al cliente).
                $table->timestamp('number_locked_at')->nullable()->after('number');
            });
        }

        // I documenti già generati tengono il numero stampato sul PDF. Non si
        // sa quali preventivi siano stati inviati, quindi restano bloccati. Le
        // numerazioni nuove partono da 1: i vecchi numeri hanno sei cifre e non
        // si confondono.
        DB::table('documents')->select('id', 'type')->whereIn('type', ['quote', 'purchase_order', 'contract'])->orderBy('id')
            ->chunkById(500, function ($documents): void {
                foreach ($documents as $document) {
                    $parameters = DB::table('document_versions')->where('document_id', $document->id)
                        ->orderBy('version_number', $document->type === 'contract' ? 'desc' : 'asc')->value('parameters');
                    $number = json_decode((string) $parameters, true)['document_number'] ?? null;

                    if ($number === null || DB::table('documents')->where('number', $number)->exists()) {
                        continue;
                    }

                    DB::table('documents')->where('id', $document->id)->update(['number' => $number, 'number_locked_at' => now()]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropUnique(['number']);
            $table->dropColumn(['number', 'number_locked_at']);
        });
    }
};
