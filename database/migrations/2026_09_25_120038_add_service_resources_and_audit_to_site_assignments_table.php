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
        Schema::table('site_assignments', function (Blueprint $table) {
            $table->foreignId('service_plan_id')->nullable()->after('customer_site_id')
                ->constrained()->nullOnDelete();
            // La chiave esterna verso ip_assignments la aggiunge il plugin
            // isp-network: senza, quella tabella non esiste.
            $table->foreignId('ip_assignment_id')->nullable()->after('service_plan_id');
            $table->foreignId('asset_assignment_id')->nullable()->after('ip_assignment_id')
                ->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('vlan_id')->nullable()->after('label');
            $table->foreignId('created_by_id')->nullable()->after('notes')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_id')->nullable()->after('created_by_id')
                ->constrained('users')->nullOnDelete();

            $table->index(['customer_site_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('site_assignments', function (Blueprint $table) {
            $table->dropIndex(['customer_site_id', 'status']);
            $table->dropConstrainedForeignId('updated_by_id');
            $table->dropConstrainedForeignId('created_by_id');
            $table->dropConstrainedForeignId('asset_assignment_id');
            $table->dropColumn('ip_assignment_id');
            $table->dropConstrainedForeignId('service_plan_id');
            $table->dropColumn('vlan_id');
        });
    }
};
