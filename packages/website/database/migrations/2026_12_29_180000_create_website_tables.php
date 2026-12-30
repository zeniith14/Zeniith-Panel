<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10)->default('page');
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('summary', 300)->nullable();
            $table->text('body')->nullable();
            $table->boolean('in_menu')->default(false);
            $table->boolean('is_published')->default(false);
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'is_published', 'published_at']);
        });
        Schema::create('website_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 255);
            $table->string('phone', 60)->nullable();
            $table->string('company', 150)->nullable();
            $table->text('message');
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_messages');
        Schema::dropIfExists('website_pages');
    }
};
