<?php

namespace Modules\Helpdesk\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Helpdesk\Mail\PortalLinkMail;
use Modules\Helpdesk\Mail\TicketReplyMail;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Models\Stage;
use Modules\Helpdesk\Models\Team;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Models\TicketType;
use Throwable;

/** Tutte le scritture sui ticket passano da qui: SLA, assegnazione e cronologia restano coerenti. */
class TicketService
{
    public function __construct(private readonly SlaClock $clock) {}

    /** @param array<string, mixed> $attributes */
    public function open(array $attributes, ?User $author = null): Ticket
    {
        return DB::transaction(function () use ($attributes, $author): Ticket {
            $ticket = new Ticket(['priority' => 'medium', ...$attributes, 'created_by_id' => $author?->id]);
            $ticket->stage()->associate(Stage::first('open'));
            $ticket->stage_changed_at = now();

            if ($ticket->team_id === null) {
                $ticket->team()->associate(Team::query()->where('is_active', true)->orderBy('id')->first());
            }

            $ticket->assignee_id ??= $this->nextAssigneeId($ticket->team);
            $ticket->assigned_at = $ticket->assignee_id === null ? null : now();
            $this->clock->applyTargets($ticket);
            $ticket->save();

            $this->event($ticket, $author, $ticket->assignee === null ? 'Ticket aperto' : "Ticket aperto e assegnato a {$ticket->assignee->name}");

            return $ticket;
        });
    }

    /** @param array<string, mixed> $attributes */
    public function update(Ticket $ticket, array $attributes, ?User $author = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $attributes, $author): Ticket {
            $before = $this->describe($ticket);
            $stageId = $attributes['stage_id'] ?? $ticket->stage_id;
            unset($attributes['stage_id']);

            $ticket->fill($attributes);

            // Le relazioni già caricate puntano ancora ai valori di prima.
            foreach (['team', 'type', 'assignee', 'customer', 'site', 'service'] as $relation) {
                $ticket->unsetRelation($relation);
            }

            if ($ticket->isDirty('team_id') && ! array_key_exists('assignee_id', $attributes)) {
                $isMember = $ticket->team?->members()->whereKey($ticket->assignee_id)->exists() ?? true;
                $ticket->assignee_id = $isMember && $ticket->assignee_id !== null ? $ticket->assignee_id : $this->nextAssigneeId($ticket->team);
                $ticket->unsetRelation('assignee');
            }
            if ($ticket->isDirty('assignee_id')) {
                $ticket->assigned_at = $ticket->assignee_id === null ? null : now();
            }
            if ($ticket->isDirty(['team_id', 'priority'])) {
                $this->clock->applyTargets($ticket);
            }
            $resolved = false;
            if ((int) $stageId !== $ticket->stage_id) {
                $wasClosed = $ticket->stage->isClosed();
                $stage = Stage::query()->findOrFail($stageId);
                $this->clock->changeStage($ticket, $stage);
                $resolved = ! $wasClosed && $stage->category === 'done';
            }

            $ticket->save();

            $changes = [];
            foreach ($this->describe($ticket) as $label => $value) {
                if ($before[$label] !== $value) {
                    $changes[] = "{$label}: ".($before[$label] ?? 'nessuno').' → '.($value ?? 'nessuno');
                }
            }
            if ($changes !== []) {
                $this->event($ticket, $author, implode("\n", $changes));
            }
            if ($resolved && Portal::allows($ticket)) {
                DB::afterCommit(fn () => Mail::to($ticket->contact_email)->queue(new PortalLinkMail(
                    "[{$ticket->number}] Come è andata?",
                    "Abbiamo chiuso la richiesta «{$ticket->title}». Ci lasci un voto?",
                    Portal::ticketUrl($ticket),
                    'Dai un voto',
                )));
            }

            return $ticket;
        });
    }

    public function rate(Ticket $ticket, int $rating, ?string $comment): void
    {
        DB::transaction(function () use ($ticket, $rating, $comment): void {
            $ticket->forceFill(['rating' => $rating, 'rating_comment' => $comment, 'rated_at' => now()])->save();
            $this->event($ticket, null, 'Voto del cliente: '.Ticket::RATINGS[$rating].(filled($comment) ? "\n{$comment}" : ''));
        });
    }

    /**
     * @param  User|null  $author  Nessuno per i messaggi arrivati via email.
     * @param  'reply'|'note'|'customer'  $kind
     * @param  list<UploadedFile>  $files
     * @param  array{emailed_from?: string, email_message_id?: string}  $origin  Da quale email arriva il messaggio.
     */
    public function addMessage(Ticket $ticket, ?User $author, string $kind, string $body, ?int $minutes = null, array $files = [], ?string $emailTo = null, ?int $stageId = null, array $origin = []): Message
    {
        $stored = [];

        try {
            $message = DB::transaction(function () use ($ticket, $author, $kind, $body, $minutes, $files, $emailTo, $stageId, $origin, &$stored): Message {
                $message = $ticket->messages()->create([
                    'user_id' => $author?->id, 'kind' => $kind, 'body' => $body, 'minutes' => $minutes, 'emailed_to' => $emailTo,
                    // Il riferimento va deciso ora: la risposta del cliente citerà questo.
                    'email_message_id' => $emailTo === null ? null : Str::uuid().'@'.Str::after((string) config('mail.from.address'), '@'),
                    ...$origin,
                ]);

                foreach ($files as $file) {
                    $stored[] = $path = $file->store("helpdesk/{$ticket->id}", 'local');
                    $message->attachments()->create([
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType(),
                        'size_bytes' => $file->getSize(),
                    ]);
                }

                if ($kind === 'reply' && $ticket->first_responded_at === null) {
                    $ticket->first_responded_at = now();
                }
                // Anche senza altre modifiche il ticket risulta aggiornato ora.
                $ticket->touch();

                if ($stageId === null && $kind === 'customer' && $ticket->stage->category !== 'open') {
                    $stageId = Stage::query()->where('category', 'open')->orderByDesc('position')->value('id');
                }
                if ($stageId !== null && $stageId !== $ticket->stage_id) {
                    $this->update($ticket, ['stage_id' => $stageId], $author);
                }

                return $message;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);

            throw $exception;
        }

        // Fuori dalla transazione: la coda non deve trovare un messaggio non ancora salvato.
        if ($emailTo !== null) {
            Mail::to($emailTo)->queue(new TicketReplyMail($message));
        }

        return $message;
    }

    /** Allega un testo generato dal pannello (es. la trascrizione di una chiamata). */
    public function attachText(Ticket $ticket, string $note, string $name, string $content): void
    {
        $path = "helpdesk/{$ticket->id}/".uniqid('', true).'.txt';
        Storage::disk('local')->put($path, $content);

        $ticket->messages()->create(['kind' => 'note', 'body' => $note])->attachments()->create([
            'path' => $path, 'original_name' => $name, 'mime_type' => 'text/plain', 'size_bytes' => strlen($content),
        ]);
    }

    public function event(Ticket $ticket, ?User $author, string $body): void
    {
        $ticket->messages()->create(['user_id' => $author?->id, 'kind' => 'event', 'body' => $body]);
    }

    private function nextAssigneeId(?Team $team): ?int
    {
        if ($team === null || $team->assignment_method === 'manual') {
            return null;
        }

        $members = $team->members()->pluck('users.id');

        if ($team->assignment_method === 'balanced') {
            $load = Ticket::query()->active()->whereIn('assignee_id', $members)->groupBy('assignee_id')
                ->selectRaw('assignee_id, count(*) as total')->pluck('total', 'assignee_id');

            return $members->sortBy(fn (int $id): int => (int) ($load[$id] ?? 0))->first();
        }

        // A turno: tocca a chi non riceve un ticket del team da più tempo.
        $last = $team->tickets()->whereIn('assignee_id', $members)->groupBy('assignee_id')
            ->selectRaw('assignee_id, max(id) as last_ticket')->pluck('last_ticket', 'assignee_id');

        return $members->sortBy(fn (int $id): int => (int) ($last[$id] ?? 0))->first();
    }

    /** @return array<string, string|null> Campi seguiti dalla cronologia, già leggibili. */
    private function describe(Ticket $ticket): array
    {
        $site = $ticket->site;

        return [
            'Numero' => $ticket->number,
            'Titolo' => $ticket->title,
            'Stato' => $ticket->stage->name,
            'Priorità' => Ticket::PRIORITIES[$ticket->priority],
            'Team' => $ticket->team?->name,
            'Assegnato a' => $ticket->assignee?->name,
            'Tipologia' => TicketType::query()->whereKey($ticket->type_id)->value('name'),
            'Cliente' => $ticket->customer?->name,
            'Sede' => $site === null ? null : ($site->name ?: $site->fullAddress()),
            'Servizio' => $ticket->service?->label ?? $ticket->service?->service_type,
            'Intervento' => Ticket::INTERVENTION_MODES[$ticket->intervention_mode] ?? null,
        ];
    }
}
