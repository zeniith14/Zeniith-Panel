<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Il cronometro acceso da una persona; fermandolo diventa una riga del foglio ore. */
class Timer extends Model
{
    protected $table = 'project_timers';

    protected $fillable = ['user_id', 'project_id', 'project_task_id', 'description', 'started_at'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'project_task_id');
    }
}
