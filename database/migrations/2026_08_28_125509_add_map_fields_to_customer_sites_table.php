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
            $table->string('country')->nullable()->after('postal_code');
            $table->decimal('lat', 10, 7)->nullable()->after('country');
            $table->decimal('lng', 10, 7)->nullable()->after('lat');
            $table->string('position_source', 20)->nullable()->after('lng');
            $table->string('geocoded_address')->nullable()->after('position_source');
            $table->timestamp('geocoded_at')->nullable()->after('geocoded_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropColumn([
                'country',
                'lat',
                'lng',
                'position_source',
                'geocoded_address',
                'geocoded_at',
            ]);
        });
    }
};
