<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderLog extends Model
{
    /** Etichette italiane delle azioni registrate. */
    public const ACTIONS = [
        'created' => 'Ordine creato',
        'updated' => 'Ordine modificato',
        'status_changed' => 'Stato cambiato',
        'timer_started' => 'Timer avviato',
        'timer_stopped' => 'Timer fermato',
        'time_logged' => 'Ore registrate',
        'note_added' => 'Nota aggiunta',
        'ticket_linked' => 'Ticket collegato',
        'ticket_unlinked' => 'Ticket scollegato',
        'contract_generated' => 'Contratto generato',
    ];

    protected $fillable = ['work_order_id', 'user_id', 'action', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    private const STATUS_LABELS = ['scheduled' => 'Pianificato', 'in_progress' => 'In corso', 'completed' => 'Completato', 'cancelled' => 'Annullato'];

    private const FIELD_LABELS = [
        'title' => 'titolo', 'description' => 'descrizione', 'status' => 'stato', 'priority' => 'priorità',
        'zammad_state' => 'stato Zammad', 'technician_id' => 'tecnico', 'scheduled_start' => 'inizio', 'scheduled_end' => 'fine', 'customer_site_id' => 'sede',
    ];

    /** Riassunto in una riga dei dettagli dell'azione. */
    public function describe(): string
    {
        $meta = $this->meta ?? [];

        return match ($this->action) {
            'status_changed' => (self::STATUS_LABELS[$meta['from'] ?? ''] ?? '?').' → '.(self::STATUS_LABELS[$meta['to'] ?? ''] ?? '?').(($meta['reason'] ?? null) === 'timer' ? ' (avvio timer)' : ''),
            'updated' => 'Campi modificati: '.collect($meta['changes'] ?? [])->keys()->map(fn (string $field) => self::FIELD_LABELS[$field] ?? $field)->implode(', '),
            'created' => (string) ($meta['title'] ?? ''),
            'timer_stopped' => isset($meta['minutes']) ? $meta['minutes'].' min' : '',
            'time_logged' => ($meta['minutes'] ?? '?').' min'.(filled($meta['note'] ?? null) ? ' · '.$meta['note'] : ''),
            'note_added' => ($meta['attachments'] ?? 0) > 0 ? $meta['attachments'].' allegati' : '',
            'ticket_linked', 'ticket_unlinked' => 'Ticket #'.($meta['ticket'] ?? '?'),
            'contract_generated' => ($meta['document'] ?? '').' v'.($meta['version'] ?? '?'),
            default => '',
        };
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
