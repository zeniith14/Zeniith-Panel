<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            // Un ticket Zammad senza cliente riconoscibile o senza data di
            // intervento deve comunque generare un ordine ("da associare").
            $table->foreignId('customer_site_id')->nullable()->change();

            $table->string('zammad_state', 40)->nullable()->after('status');
            $table->string('zammad_group')->nullable()->after('zammad_state');
            $table->string('intervention_mode')->nullable()->after('zammad_group');
            $table->string('zammad_owner_name')->nullable()->after('intervention_mode');
            $table->string('zammad_owner_email')->nullable()->after('zammad_owner_name');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table): void {
            $table->dropColumn(['zammad_state', 'zammad_group', 'intervention_mode', 'zammad_owner_name', 'zammad_owner_email']);
        });
    }
};
