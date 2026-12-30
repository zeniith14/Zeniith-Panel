<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Spento finché non lo si accende: è una pagina aperta al pubblico.
        Schema::table('helpdesk_teams', function (Blueprint $table): void {
            $table->boolean('portal_enabled')->default(false);
        });

        Schema::table('helpdesk_tickets', function (Blueprint $table): void {
            // 1 scontento, 2 così così, 3 contento.
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('rating_comment', 1000)->nullable();
            $table->timestamp('rated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('helpdesk_teams', fn (Blueprint $table) => $table->dropColumn('portal_enabled'));
        Schema::table('helpdesk_tickets', fn (Blueprint $table) => $table->dropColumn(['rating', 'rating_comment', 'rated_at']));
    }
};
