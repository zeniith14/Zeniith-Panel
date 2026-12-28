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
        Schema::create('customer_folder_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_item_id')->constrained('customer_folder_items')->cascadeOnDelete();
            $table->string('grantee_type', 16);
            $table->unsignedBigInteger('grantee_id');
            $table->string('level', 16);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['folder_item_id', 'grantee_type', 'grantee_id'], 'customer_folder_permission_unique');
            $table->index(['grantee_type', 'grantee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_folder_permissions');
    }
};
