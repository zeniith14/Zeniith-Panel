<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_spaces', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 130)->unique();
            $table->string('description', 500)->nullable();
            $table->string('visibility', 20)->default('internal')->index(); // internal | public
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('knowledge_articles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('space_id')->constrained('knowledge_spaces')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->string('title', 200);
            $table->string('slug', 210);
            $table->string('summary', 500)->nullable();
            $table->longText('body');
            $table->string('tags', 500)->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft | published | archived
            $table->boolean('is_pinned')->default(false);
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['space_id', 'slug']);
        });

        Schema::create('knowledge_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('knowledge_articles')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('title', 200);
            $table->longText('body');
            $table->string('change_note', 255)->nullable();
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['article_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_revisions');
        Schema::dropIfExists('knowledge_articles');
        Schema::dropIfExists('knowledge_spaces');
    }
};
