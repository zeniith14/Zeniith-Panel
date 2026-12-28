<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chiave esterna e indici che prima creavano due migrazioni del core, quando
 * questo plugin era sempre presente. Sulle installazioni nate allora esistono
 * già: si aggiunge solo ciò che manca.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: list<string>}> */
    private const INDEXES = [
        ['ip_blocks', ['name']],
        ['ip_subnets', ['cidr']],
        ['ip_subnets', ['ip_block_id', 'cidr']],
        ['ip_addresses', ['created_at']],
    ];

    public function up(): void
    {
        if (! $this->hasForeignKey()) {
            Schema::table('site_assignments', function (Blueprint $table): void {
                $table->foreign('ip_assignment_id')->references('id')->on('ip_assignments')->nullOnDelete();
            });
        }

        foreach (self::INDEXES as [$tableName, $columns]) {
            if (! Schema::hasIndex($tableName, $columns)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->index($columns));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$tableName, $columns]) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($columns));
        }

        Schema::table('site_assignments', function (Blueprint $table): void {
            $table->dropForeign(['ip_assignment_id']);
        });
    }

    private function hasForeignKey(): bool
    {
        return collect(Schema::getForeignKeys('site_assignments'))
            ->contains(fn (array $key): bool => $key['columns'] === ['ip_assignment_id']);
    }
};
