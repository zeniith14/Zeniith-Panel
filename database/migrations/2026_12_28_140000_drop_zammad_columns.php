<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Il pannello non si collega più a Zammad. Le colonne che contenevano i suoi
 * riferimenti vengono tolte solo se vuote: chi lo usava non perde nulla.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'customers' => ['zammad_organization_id', 'zammad_synced_at'],
        'work_orders' => ['zammad_ticket_id', 'zammad_ticket_number', 'zammad_state', 'zammad_group', 'intervention_mode', 'zammad_owner_name', 'zammad_owner_email'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $columns = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn($table, $column)
                && DB::table($table)->whereNotNull($column)->doesntExist()));

            if (in_array('zammad_ticket_id', $columns, true)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex(['zammad_ticket_id']));
            }

            if ($columns !== []) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($columns));
            }
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('customers', 'zammad_organization_id')) {
                $table->unsignedBigInteger('zammad_organization_id')->nullable();
            }
            if (! Schema::hasColumn('customers', 'zammad_synced_at')) {
                $table->timestamp('zammad_synced_at')->nullable();
            }
        });

        Schema::table('work_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('work_orders', 'zammad_ticket_id')) {
                $table->unsignedBigInteger('zammad_ticket_id')->nullable()->index();
            }
            foreach (['zammad_ticket_number', 'zammad_state', 'zammad_group', 'intervention_mode', 'zammad_owner_name', 'zammad_owner_email'] as $column) {
                if (! Schema::hasColumn('work_orders', $column)) {
                    $table->string($column)->nullable();
                }
            }
        });
    }
};
