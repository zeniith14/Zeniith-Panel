<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intervention_reports', function (Blueprint $table): void {
            $table->longText('customer_signature_image')->nullable();
            $table->boolean('include_notes')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('intervention_reports', function (Blueprint $table): void {
            $table->dropColumn(['customer_signature_image', 'include_notes']);
        });
    }
};
