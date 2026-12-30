<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_automations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('list_id')->constrained('marketing_lists')->cascadeOnDelete();
            $table->string('name', 150);
            $table->dateTime('active_since')->nullable();
            $table->timestamps();
        });
        Schema::create('marketing_automation_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_id')->constrained('marketing_automations')->cascadeOnDelete();
            $table->unsignedSmallInteger('delay_days')->default(0);
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamps();
        });
        Schema::create('marketing_automation_sends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('step_id')->constrained('marketing_automation_steps')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('marketing_subscribers')->cascadeOnDelete();
            $table->string('status', 10)->default('sent');
            $table->timestamps();
            $table->unique(['step_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_automation_sends');
        Schema::dropIfExists('marketing_automation_steps');
        Schema::dropIfExists('marketing_automations');
    }
};
