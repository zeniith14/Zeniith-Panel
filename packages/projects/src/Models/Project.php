<?php

namespace Modules\Projects\Models;

use App\Models\Customer;
use App\Models\Document;
use App\Models\User;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const STATUSES = [
        'planned' => 'Da avviare',
        'active' => 'In corso',
        'on_hold' => 'Fermo',
        'completed' => 'Completato',
        'cancelled' => 'Annullato',
    ];

    protected $fillable = ['number', 'name', 'description', 'status', 'customer_id', 'document_id', 'manager_id', 'start_date', 'due_date', 'hourly_rate'];

    protected function casts(): array
    {
        return ['start_date' => 'immutable_date', 'due_date' => 'immutable_date', 'hourly_rate' => 'decimal:2'];
    }

    protected static function newFactory(): ProjectFactory
    {
        return ProjectFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('due_date')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->orderBy('start_date')->orderBy('id');
    }
}
