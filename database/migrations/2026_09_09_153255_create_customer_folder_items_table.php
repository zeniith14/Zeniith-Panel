<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('customer_folder_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('customer_folder_items')->cascadeOnDelete();
            $table->string('type', 16);
            $table->string('name');
            $table->string('normalized_name')->nullable();
            $table->string('active_name')->nullable();
            $table->boolean('is_root')->default(false);
            $table->boolean('root_marker')->nullable();
            $table->uuid('disk_filename')->nullable()->unique();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('original_extension', 16)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['customer_id', 'root_marker']);
            $table->unique(['parent_id', 'active_name']);
            $table->index(['customer_id', 'parent_id', 'type']);
        });

        DB::table('customers')->orderBy('id')->select(['id'])->chunkById(500, function ($customers): void {
            $now = now();
            DB::table('customer_folder_items')->insert($customers->map(fn ($customer): array => [
                'customer_id' => $customer->id,
                'parent_id' => null,
                'type' => 'folder',
                'name' => 'Cartelle',
                'normalized_name' => null,
                'active_name' => null,
                'is_root' => true,
                'root_marker' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_folder_items');
    }
};
