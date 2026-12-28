<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('infrastructure_node_ports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infrastructure_node_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('port_type', 20)->default('ethernet');
            $table->unsignedInteger('speed_mbps')->nullable();
            $table->string('status', 20)->default('enabled');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->unique(['infrastructure_node_id', 'name']);
        });

        Schema::table('infrastructure_links', function (Blueprint $table): void {
            // Una porta può appartenere al massimo a un link (su un solo lato).
            $table->foreignId('source_port_id')->nullable()->after('destination_pop_id')
                ->unique()->constrained('infrastructure_node_ports')->restrictOnDelete();
            $table->foreignId('destination_port_id')->nullable()->after('source_port_id')
                ->unique()->constrained('infrastructure_node_ports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('infrastructure_links', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('destination_port_id');
            $table->dropConstrainedForeignId('source_port_id');
        });
        Schema::dropIfExists('infrastructure_node_ports');
    }
};
