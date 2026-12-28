<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Cosa da fare entro una data su un record qualsiasi (ticket, cliente):
 * richiamare, scrivere, incontrare. Il record usa HasRecordTimeline.
 */
class RecordActivity extends Model
{
    public const TYPES = ['call' => 'Chiamata', 'email' => 'Email', 'meeting' => 'Appuntamento', 'todo' => 'Da fare'];

    protected $fillable = ['type', 'summary', 'due_date', 'assigned_to_id', 'created_by_id', 'completed_at', 'completed_by_id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'completed_at' => 'datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<RecordActivity> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at');
    }
}
