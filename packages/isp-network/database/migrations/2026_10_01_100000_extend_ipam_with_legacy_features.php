<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IPAM come nel vecchio pannello: blocchi con origine e fornitore, subnet operative
 * (annunciate da un BRAS, in un kit) e subnet "cliente" ricavate da quelle operative,
 * assegnabili a un servizio come singolo IP o come intera subnet.
 * Modifica solo additiva: i dati esistenti restano validi (le subnet esistenti
 * diventano "operative").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ip_blocks', function (Blueprint $table): void {
            $table->string('source_type', 30)->nullable()->after('type');
            $table->string('source_name')->nullable()->after('source_type');
            $table->string('announcer')->nullable()->after('source_name');
            $table->string('access_kit')->nullable()->after('announcer');
            $table->string('status', 20)->default('active')->after('access_kit');
        });

        Schema::table('ip_subnets', function (Blueprint $table): void {
            $table->string('subnet_kind', 20)->default('operational')->after('ip_block_id');
            $table->foreignId('parent_subnet_id')->nullable()->after('subnet_kind')
                ->constrained('ip_subnets')->restrictOnDelete();
            $table->string('announcer')->nullable()->after('gateway');
            $table->string('status', 20)->default('free')->after('announcer');

            $table->index(['subnet_kind', 'ip_block_id']);
        });

        Schema::table('ip_assignments', function (Blueprint $table): void {
            $table->string('assignment_type', 20)->default('single_ip')->after('id');
            $table->foreignId('ip_subnet_id')->nullable()->after('ip_address_id')
                ->constrained('ip_subnets')->restrictOnDelete();
            $table->text('notes')->nullable();

            $table->index(['assignment_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('ip_assignments', function (Blueprint $table): void {
            $table->dropIndex(['assignment_type', 'status']);
            $table->dropConstrainedForeignId('ip_subnet_id');
            $table->dropColumn(['assignment_type', 'notes']);
        });
        Schema::table('ip_subnets', function (Blueprint $table): void {
            $table->dropIndex(['subnet_kind', 'ip_block_id']);
            $table->dropConstrainedForeignId('parent_subnet_id');
            $table->dropColumn(['subnet_kind', 'announcer', 'status']);
        });
        Schema::table('ip_blocks', function (Blueprint $table): void {
            $table->dropColumn(['source_type', 'source_name', 'announcer', 'access_kit', 'status']);
        });
    }
};
