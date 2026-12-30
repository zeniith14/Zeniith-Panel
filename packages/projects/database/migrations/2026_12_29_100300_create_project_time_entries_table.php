<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->decimal('hourly_rate', 10, 2)->nullable();
        });

        Schema::create('project_time_entries', function (Blueprint $table): void {
            $table->id();
            // Le ore sono un dato di lavoro e di fatturazione: un progetto che ne ha non si elimina.
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained('project_tasks')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('worked_on');
            $table->decimal('hours', 5, 2);
            $table->string('description', 500)->nullable();
            $table->boolean('billable')->default(true);
            // Senza chiave esterna: la tabella delle fatture è di un altro plugin.
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'worked_on']);
            $table->index(['project_id', 'worked_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_time_entries');
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn('hourly_rate');
        });
    }
};
