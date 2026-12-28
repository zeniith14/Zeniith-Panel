<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il tipo di sede serve ovunque nel core, ma la colonna la creava solo il
 * plugin danea-sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customer_sites', 'site_type')) {
            Schema::table('customer_sites', function (Blueprint $table): void {
                $table->string('site_type', 20)->default('operational')->after('parent_id')->index();
            });
        }
    }

    public function down(): void
    {
        // Nelle installazioni più vecchie la colonna esisteva già.
    }
};
