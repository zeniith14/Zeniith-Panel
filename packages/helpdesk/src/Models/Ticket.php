<?php

namespace Modules\Helpdesk\Models;

use App\Models\Concerns\HasDocumentSequence;
use App\Models\Concerns\HasRecordTimeline;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasDocumentSequence, HasFactory, HasRecordTimeline;

    /** Dalla meno alla più urgente. */
    public const PRIORITIES = ['low' => 'Bassa', 'medium' => 'Media', 'high' => 'Alta', 'urgent' => 'Urgente'];

    public const INTERVENTION_MODES = ['remote' => 'Da remoto', 'on_site' => 'In sede'];

    /** Voti che il cliente può dare a una richiesta risolta. */
    public const RATINGS = [1 => 'Scontento', 2 => 'Così così', 3 => 'Contento'];

    protected $table = 'helpdesk_tickets';

    protected $fillable = [
        'title', 'description', 'channel', 'customer_id', 'customer_site_id', 'site_assignment_id',
        'contact_name', 'contact_email', 'contact_phone', 'team_id', 'stage_id', 'type_id', 'assignee_id',
        'created_by_id', 'priority', 'intervention_mode', 'number',
    ];

    protected function casts(): array
    {
        return [
            'stage_changed_at' => 'datetime',
            'assigned_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'resolved_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_paused_minutes' => 'integer',
            'rating' => 'integer',
            'rated_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return TicketFactory::new();
    }

    protected function sequenceKey(): string
    {
        return 'ticket';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SiteAssignment::class, 'site_assignment_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TicketType::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function workOrders(): BelongsToMany
    {
        return $this->belongsToMany(WorkOrder::class, 'helpdesk_ticket_work_order');
    }

    /** Ticket su cui c'è ancora da lavorare. */
    public function scopeActive(Builder $query): void
    {
        $query->whereHas('stage', fn (Builder $stage) => $stage->whereIn('category', Stage::ACTIVE));
    }

    /**
     * Ticket attivi che hanno superato la prima risposta o la risoluzione.
     * Mentre il conto è in pausa vale il momento in cui si è fermato.
     */
    public function scopeLate(Builder $query): void
    {
        $query->active()->where(function (Builder $late): void {
            $late->where(fn (Builder $q) => $q->whereNull('first_responded_at')->where('first_response_due_at', '<', now()))
                ->orWhere(fn (Builder $q) => $q->whereNull('sla_paused_at')->where('resolution_due_at', '<', now()))
                ->orWhereColumn('resolution_due_at', '<', 'sla_paused_at');
        });
    }

    /** Filtri rapidi condivisi da menu, board ed elenco. */
    public function scopeFiltered(Builder $query, ?string $filter, User $user): void
    {
        match ($filter) {
            'mine' => $query->active()->where('assignee_id', $user->id),
            'unassigned' => $query->active()->whereNull('assignee_id'),
            'late' => $query->late(),
            default => null,
        };
    }
}
