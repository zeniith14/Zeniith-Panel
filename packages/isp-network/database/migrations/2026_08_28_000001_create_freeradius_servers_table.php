<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('freeradius_servers', function (Blueprint $table) {
            $table->id();

            $table->string('name')->unique();

            $table->boolean('enabled')->default(false);

            $table->string('host')->nullable();

            $table->unsignedInteger('port')->default(3306);

            $table->string('database')->nullable();

            $table->string('username')->nullable();

            $table->text('password')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('freeradius_servers');
    }
};
