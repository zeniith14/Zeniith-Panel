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
        Schema::create('network_access_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('infrastructure_pop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('freeradius_server_id')->nullable()->constrained('freeradius_servers')->nullOnDelete();
            $table->string('name')->unique();
            $table->string('hostname')->nullable();
            $table->ipAddress('management_ip')->nullable();
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('network_access_servers');
    }
};
