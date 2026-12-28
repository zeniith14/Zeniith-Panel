<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Due colonne che il core usa ovunque (tipo di sede, clienti esclusi) ma che
 * creava solo il plugin danea-sync: servono anche senza quel plugin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customer_sites', 'site_type')) {
            Schema::table('customer_sites', function (Blueprint $table): void {
                $table->string('site_type', 20)->default('operational')->after('parent_id');
            });
        }

        if (! Schema::hasColumn('customers', 'danea_excluded_at')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->timestamp('danea_excluded_at')->nullable()->after('danea_code');
            });
        }
    }

    public function down(): void
    {
        // Le colonne possono essere del plugin danea-sync, che le toglie da sé.
    }
};
