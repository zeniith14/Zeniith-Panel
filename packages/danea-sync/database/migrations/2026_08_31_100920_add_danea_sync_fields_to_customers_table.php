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
        Schema::table('customers', function (Blueprint $table) {
            $table->integer('danea_internal_id')->nullable()->after('danea_code')->index();
            $table->string('danea_extra1')->nullable()->after('danea_internal_id');
            $table->boolean('has_connectivity_services')->default(false)->after('danea_extra1');
            $table->timestamp('danea_synced_at')->nullable()->after('has_connectivity_services');

            // La crea anche il core, che la usa pure senza questo plugin.
            if (! Schema::hasColumn('customers', 'danea_excluded_at')) {
                $table->timestamp('danea_excluded_at')->nullable()->after('danea_synced_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['danea_internal_id']);
            $table->dropColumn([
                'danea_internal_id',
                'danea_extra1',
                'has_connectivity_services',
                'danea_synced_at',
                'danea_excluded_at',
            ]);
        });
    }
};
