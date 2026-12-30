<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['todo' => 'Da fare', 'doing' => 'In corso', 'review' => 'Da controllare', 'done' => 'Fatta'];

    /** @var array<string, string> */
    public const PRIORITIES = ['low' => 'Bassa', 'normal' => 'Normale', 'high' => 'Alta'];

    /** @var array<string, string> */
    public const REPEAT_UNITS = ['day' => 'Giorni', 'week' => 'Settimane', 'month' => 'Mesi', 'year' => 'Anni'];

    protected $table = 'project_tasks';

    protected $fillable = [
        'project_id', 'project_milestone_id', 'parent_id', 'title', 'assignee_id', 'status', 'priority',
        'start_date', 'end_date', 'estimated_hours', 'progress', 'linked_type', 'linked_id', 'description',
        'repeat_unit', 'repeat_interval', 'repeat_until',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'estimated_hours' => 'decimal:2',
            'progress' => 'integer',
            'repeat_interval' => 'integer',
            'repeat_until' => 'immutable_date',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class, 'project_task_id')->oldest('id');
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'task_id', 'depends_on_id')->withTimestamps();
    }
}
