<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->string('repeat_unit', 10)->nullable();
            $table->unsignedSmallInteger('repeat_interval')->nullable();
            $table->date('repeat_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->dropColumn(['repeat_unit', 'repeat_interval', 'repeat_until']);
        });
    }
};
