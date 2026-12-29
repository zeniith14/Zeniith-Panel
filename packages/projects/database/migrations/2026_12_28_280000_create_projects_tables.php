<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 100)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('planned');
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            // L'ordine o il contratto da cui nasce.
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('project_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('project_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_milestone_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('project_tasks')->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('todo');
            $table->string('priority', 20)->default('normal');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('estimated_hours', 8, 2)->nullable();
            $table->unsignedSmallInteger('progress')->default(0);
            // Collegamento facoltativo a un ordine di lavoro o a un ticket.
            $table->string('linked_type', 30)->nullable();
            $table->unsignedBigInteger('linked_id')->nullable();
            $table->timestamps();

            $table->index(['linked_type', 'linked_id']);
        });

        // Finish-to-start: l'attività comincia quando quella da cui dipende è finita.
        Schema::create('task_dependencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('project_tasks')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'depends_on_id']);
        });
    }

    public function down(): void
    {
        foreach (['task_dependencies', 'project_tasks', 'project_milestones', 'projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
