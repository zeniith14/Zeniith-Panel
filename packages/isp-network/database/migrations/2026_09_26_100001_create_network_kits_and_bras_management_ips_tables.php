<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_kits', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 100)->index();
            $table->string('code', 150)->unique();
            $table->string('name', 150);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('network_bras_management_ips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('network_access_server_id')->constrained()->cascadeOnDelete();
            $table->string('label', 150)->nullable();
            $table->string('management_ip', 45);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['network_access_server_id', 'management_ip'], 'bras_mgmt_ips_nas_ip_unique');
        });

        Schema::table('ip_subnets', function (Blueprint $table): void {
            $table->foreignId('network_kit_id')->nullable()->after('ip_block_id')
                ->constrained('network_kits')->restrictOnDelete();
            $table->foreignId('network_access_server_id')->nullable()->after('network_kit_id')
                ->constrained('network_access_servers')->restrictOnDelete();
        });

        Schema::table('ip_assignments', function (Blueprint $table): void {
            $table->timestamp('released_at')->nullable()->after('assigned_at');
        });
    }

    public function down(): void
    {
        Schema::table('ip_assignments', function (Blueprint $table): void {
            $table->dropColumn('released_at');
        });
        Schema::table('ip_subnets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('network_access_server_id');
            $table->dropConstrainedForeignId('network_kit_id');
        });
        Schema::dropIfExists('network_bras_management_ips');
        Schema::dropIfExists('network_kits');
    }
};
