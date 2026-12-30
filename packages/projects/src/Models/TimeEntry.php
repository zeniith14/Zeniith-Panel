<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ore lavorate da una persona su un progetto, in un giorno. */
class TimeEntry extends Model
{
    protected $table = 'project_time_entries';

    protected $fillable = ['project_id', 'project_task_id', 'user_id', 'worked_on', 'hours', 'description', 'billable', 'invoice_id'];

    protected function casts(): array
    {
        return ['worked_on' => 'immutable_date', 'hours' => 'decimal:2', 'billable' => 'boolean'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'project_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
