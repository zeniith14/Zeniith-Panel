<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            // La crea anche il core, che la usa pure senza questo plugin.
            if (! Schema::hasColumn('customer_sites', 'site_type')) {
                $table->string('site_type', 20)->default('operational')->after('parent_id');
            }

            $table->string('danea_site_key', 100)->nullable()->after('site_type');
            $table->string('danea_destination_id', 100)->nullable()->after('danea_site_key');
            $table->json('danea_data')->nullable()->after('danea_destination_id');
            $table->timestamp('danea_synced_at')->nullable()->after('danea_data');
            $table->timestamp('danea_excluded_at')->nullable()->after('danea_synced_at');

            $table->index('site_type');
            $table->unique(['customer_id', 'danea_site_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'danea_site_key']);
            $table->dropIndex(['site_type']);
            $table->dropColumn([
                'site_type',
                'danea_site_key',
                'danea_destination_id',
                'danea_data',
                'danea_synced_at',
                'danea_excluded_at',
            ]);
        });
    }
};
