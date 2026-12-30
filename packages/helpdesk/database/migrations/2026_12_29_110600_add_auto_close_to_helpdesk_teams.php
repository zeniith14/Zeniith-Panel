<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('helpdesk_teams', function (Blueprint $table): void {
            // Vuoto = i ticket non si chiudono mai da soli.
            $table->unsignedSmallInteger('auto_close_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('helpdesk_teams', function (Blueprint $table): void {
            $table->dropColumn('auto_close_days');
        });
    }
};
