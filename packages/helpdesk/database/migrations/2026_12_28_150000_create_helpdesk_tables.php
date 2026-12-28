<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('helpdesk_teams', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            // 'manual' | 'round_robin' (a turno) | 'balanced' (a chi ne ha meno aperti)
            $table->string('assignment_method', 20)->default('manual');
            // Orario di lavoro su cui si calcolano le SLA: giorni ISO (1 = lunedì).
            $table->json('working_days');
            $table->string('work_start', 5)->default('09:00');
            $table->string('work_end', 5)->default('18:00');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('helpdesk_team_user', function (Blueprint $table): void {
            $table->foreignId('helpdesk_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['helpdesk_team_id', 'user_id']);
        });

        Schema::create('helpdesk_mailboxes', function (Blueprint $table): void {
            $table->id();
            // I messaggi che arrivano qui diventano ticket di questo team.
            $table->foreignId('team_id')->unique()->constrained('helpdesk_teams')->cascadeOnDelete();
            $table->string('address');
            $table->string('host');
            $table->unsignedSmallInteger('port')->default(993);
            $table->string('encryption', 10)->default('ssl');
            $table->string('username');
            $table->text('password');
            $table->boolean('is_active')->default(true);
            // Fin dove si è letto. UIDVALIDITY cambia se il server rinumera i messaggi.
            $table->unsignedBigInteger('uid_validity');
            $table->unsignedBigInteger('last_uid');
            $table->timestamp('checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('helpdesk_stages', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            // Cosa significa lo stato per SLA e contatori, qualunque nome abbia:
            // 'open' | 'waiting' (SLA in pausa) | 'done' | 'cancelled'
            $table->string('category', 20);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('helpdesk_ticket_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        Schema::create('helpdesk_sla_policies', function (Blueprint $table): void {
            $table->id();
            // Senza team la regola vale per tutti quelli che non ne hanno una propria.
            $table->foreignId('team_id')->nullable()->constrained('helpdesk_teams')->cascadeOnDelete();
            $table->string('priority', 10);
            // Minuti lavorativi, nell'orario del team del ticket.
            $table->unsignedInteger('first_response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->timestamps();
            $table->unique(['team_id', 'priority']);
        });

        Schema::create('helpdesk_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('channel', 20)->default('panel');

            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_assignment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 60)->nullable();

            $table->foreignId('team_id')->nullable()->constrained('helpdesk_teams')->nullOnDelete();
            $table->foreignId('stage_id')->constrained('helpdesk_stages')->restrictOnDelete();
            $table->foreignId('type_id')->nullable()->constrained('helpdesk_ticket_types')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('priority', 10)->default('medium');
            $table->string('intervention_mode', 10)->nullable();

            $table->timestamp('stage_changed_at')->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('first_responded_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('first_response_due_at')->nullable();
            $table->timestamp('resolution_due_at')->nullable();
            // Valorizzato mentre il ticket non è in uno stato 'open'.
            $table->timestamp('sla_paused_at')->nullable();
            $table->unsignedInteger('sla_paused_minutes')->default(0);
            $table->timestamps();

            $table->index(['stage_id', 'updated_at']);
            $table->index(['assignee_id', 'stage_id']);
            $table->index('resolution_due_at');
        });

        Schema::create('helpdesk_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('helpdesk_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // 'reply' (al cliente) | 'customer' (dal cliente) | 'note' (interna) | 'event' (automatico)
            $table->string('kind', 10);
            $table->text('body');
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('emailed_to')->nullable();
            $table->string('emailed_from')->nullable();
            // Message-ID: evita i doppioni e ritrova il ticket quando il cliente risponde.
            $table->string('email_message_id', 191)->nullable()->unique();
            $table->timestamps();

            $table->index(['ticket_id', 'id']);
        });

        Schema::create('helpdesk_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('helpdesk_messages')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();
        });

        Schema::create('helpdesk_ticket_work_order', function (Blueprint $table): void {
            $table->foreignId('ticket_id')->constrained('helpdesk_tickets')->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->primary(['ticket_id', 'work_order_id']);
        });

        $this->seedDefaults();
    }

    public function down(): void
    {
        foreach (['ticket_work_order', 'attachments', 'messages', 'tickets', 'sla_policies', 'ticket_types', 'stages', 'mailboxes', 'team_user', 'teams'] as $table) {
            Schema::dropIfExists('helpdesk_'.$table);
        }
    }

    /** Configurazione di partenza: tutto si modifica poi dal pannello. */
    private function seedDefaults(): void
    {
        $stamps = ['created_at' => now(), 'updated_at' => now()];

        DB::table('helpdesk_teams')->insert([
            'name' => 'Assistenza', 'assignment_method' => 'manual', 'working_days' => json_encode([1, 2, 3, 4, 5]), ...$stamps,
        ]);

        foreach ([['Nuovo', 'open'], ['In lavorazione', 'open'], ['In attesa del cliente', 'waiting'], ['Risolto', 'done'], ['Annullato', 'cancelled']] as $position => [$name, $category]) {
            DB::table('helpdesk_stages')->insert(['name' => $name, 'category' => $category, 'position' => $position, ...$stamps]);
        }

        foreach (['Guasto', 'Richiesta', 'Amministrazione'] as $name) {
            DB::table('helpdesk_ticket_types')->insert(['name' => $name, ...$stamps]);
        }

        // Prima risposta e risoluzione, in ore lavorative.
        foreach (['urgent' => [1, 4], 'high' => [2, 9], 'medium' => [4, 18], 'low' => [9, 45]] as $priority => [$response, $resolution]) {
            DB::table('helpdesk_sla_policies')->insert([
                'priority' => $priority, 'first_response_minutes' => $response * 60, 'resolution_minutes' => $resolution * 60, ...$stamps,
            ]);
        }
    }
};
