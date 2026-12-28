<?php

namespace App\Models;

use App\Services\WorkOrderFolderService;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\Storage;

class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasFactory;

    protected $fillable = [
        'zammad_ticket_id',
        'zammad_ticket_number',
        'customer_site_id',
        'work_order_operation_template_id',
        'title',
        'description',
        'scheduled_start',
        'scheduled_end',
        'status',
        'zammad_state',
        'zammad_group',
        'intervention_mode',
        'zammad_owner_name',
        'zammad_owner_email',
        'priority',
        'technician_name',
        'technician_id',
        'assigned_by_id',
        'field_status',
        'destination',
        'taken_over_at',
        'departed_at',
        'arrived_at',
        'operation_started_at',
        'paused_at',
        'operation_closed_at',
    ];

    /** Impostato dalla sincronizzazione: la modifica arriva da Zammad e non va rimandata indietro. */
    public bool $skipZammadPush = false;

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'taken_over_at' => 'datetime',
            'departed_at' => 'datetime',
            'arrived_at' => 'datetime',
            'operation_started_at' => 'datetime',
            'paused_at' => 'datetime',
            'operation_closed_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function customer(): HasOneThrough
    {
        return $this->hasOneThrough(
            Customer::class,
            CustomerSite::class,
            'id', // FK su customer_sites
            'id', // FK su customers
            'customer_site_id', // FK locale su work_orders
            'customer_id' // FK locale su customer_sites
        );
    }

    public function interventionReport(): HasOne
    {
        return $this->hasOne(InterventionReport::class);
    }

    /**
     * L'utente reale assegnato, se l'ordine è stato creato/riassegnato dal
     * nuovo flusso (vedi migration add_assignment_fields_to_work_orders_table)
     * - null per gli ordini più vecchi che hanno solo "technician_name" come
     * testo libero.
     */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /**
     * Chi ha assegnato/riassegnato questo ordine per ultimo - la base della
     * visibilità a cascata (vedi WorkOrdersController::visibleTo()): un
     * coordinatore vede solo ciò che ha assegnato lui stesso, non l'intero
     * portafoglio aziendale.
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }

    /**
     * Nome da mostrare per il tecnico: preferisce sempre l'account reale
     * collegato (technician_id) - il testo libero "technician_name" resta
     * solo come fallback per gli ordini creati prima di questa funzionalità.
     */
    protected static function booted(): void
    {
        // Codice progressivo univoco e leggibile, derivato dall'id (mai riusato).
        static::created(function (WorkOrder $workOrder): void {
            $workOrder->forceFill(['code' => sprintf('WO-%s-%06d', now()->format('Y'), $workOrder->id)])->saveQuietly();

            // Un ordine nato da un ticket Zammad può non avere ancora il cliente: il
            // fascicolo si crea appena viene associato (vedi hook 'updated').
            if ($workOrder->customer_site_id !== null) {
                app(WorkOrderFolderService::class)->ensure($workOrder);
            }
        });

        static::updated(function (WorkOrder $workOrder): void {
            if ($workOrder->wasChanged('customer_site_id') && $workOrder->customer_site_id !== null) {
                app(WorkOrderFolderService::class)->ensure($workOrder);
            }
        });

        // Le FK eliminano le righe figlie, non i file su disco: senza questa
        // pulizia le foto e i documenti dell'intervento resterebbero orfani.
        static::deleting(function (WorkOrder $workOrder): void {
            $paths = $workOrder->attachments()->whereNull('customer_folder_item_id')->pluck('path')->filter()->all();

            if ($paths !== []) {
                Storage::disk('local')->delete($paths);
            }
        });
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(WorkOrderTimeEntry::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(WorkOrderLog::class)->latest('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(WorkOrderNote::class)->latest();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(WorkOrderAttachment::class);
    }

    public function folderItem(): HasOne
    {
        return $this->hasOne(CustomerFolderItem::class);
    }

    public function fieldEvents(): HasMany
    {
        return $this->hasMany(WorkOrderFieldEvent::class)->latest('occurred_at');
    }

    public function materialChecks(): HasMany
    {
        return $this->hasMany(WorkOrderMaterialCheck::class);
    }

    public function operationTemplate(): BelongsTo
    {
        return $this->belongsTo(WorkOrderOperationTemplate::class, 'work_order_operation_template_id');
    }

    /** Secondi lavorati: interventi chiusi più il timer eventualmente in corso. */
    public function workedSeconds(): int
    {
        $closed = (int) $this->timeEntries()->whereNotNull('ended_at')->sum('seconds');
        $running = $this->timeEntries()->whereNull('ended_at')->get()
            ->sum(fn (WorkOrderTimeEntry $entry) => max(0, (int) $entry->started_at->diffInSeconds(now())));

        return $closed + $running;
    }

    /** Eliminabile se non è legato a un ticket, oppure il ticket è annullato. */
    public function isDeletable(): bool
    {
        return $this->zammad_ticket_id === null || mb_strtolower((string) $this->zammad_state) === 'annullato';
    }

    public function technicianDisplayName(): ?string
    {
        return $this->technician?->name ?? $this->technician_name;
    }
}
