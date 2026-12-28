<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_subnets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ip_block_id')->constrained('ip_blocks')->cascadeOnDelete();

            $table->string('cidr'); // Es. "203.0.113.0/29"
            $table->string('gateway')->nullable();
            $table->unsignedSmallInteger('vlan_id')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_subnets');
    }
};
