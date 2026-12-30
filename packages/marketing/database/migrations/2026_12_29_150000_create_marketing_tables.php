<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_lists', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_subscribers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('list_id')->constrained('marketing_lists')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 190);
            $table->string('name', 150)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('status', 20)->default('subscribed')->index(); // subscribed | unsubscribed | bounced
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['list_id', 'email']);
        });

        Schema::create('marketing_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('subject', 200);
            $table->longText('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('list_id')->constrained('marketing_lists')->restrictOnDelete();
            $table->string('name', 180);
            $table->string('subject', 200);
            $table->string('from_name', 120)->nullable();
            $table->string('from_email', 190)->nullable();
            $table->longText('body');
            $table->string('cta_label', 120)->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->string('utm_source', 80)->nullable();
            $table->string('utm_medium', 80)->nullable();
            $table->string('utm_campaign', 80)->nullable();
            $table->string('status', 20)->default('draft')->index(); // draft | scheduled | sending | sent | cancelled
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('marketing_subscribers')->cascadeOnDelete();
            $table->string('email', 190);
            $table->string('track_token', 64)->unique();
            $table->string('status', 20)->default('sent'); // sent | failed
            $table->string('error_message', 500)->nullable();
            $table->timestamp('sent_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'email']);
        });
    }

    public function down(): void
    {
        foreach ([
            'marketing_deliveries',
            'marketing_campaigns',
            'marketing_templates',
            'marketing_subscribers',
            'marketing_lists',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
