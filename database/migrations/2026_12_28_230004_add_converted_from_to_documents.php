<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            // Valorizzato solo sugli ordini nati da un preventivo: l'unicità impedisce il secondo.
            $table->unsignedBigInteger('converted_from_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropUnique(['converted_from_id']);
            $table->dropColumn('converted_from_id');
        });
    }
};
