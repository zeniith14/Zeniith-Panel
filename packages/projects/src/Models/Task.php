<?php

namespace Modules\Projects\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Task extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['todo' => 'Da fare', 'doing' => 'In corso', 'review' => 'Da controllare', 'done' => 'Fatta'];

    /** @var array<string, string> */
    public const PRIORITIES = ['low' => 'Bassa', 'normal' => 'Normale', 'high' => 'Alta'];

    protected $table = 'project_tasks';

    protected $fillable = [
        'project_id', 'project_milestone_id', 'parent_id', 'title', 'assignee_id', 'status', 'priority',
        'start_date', 'end_date', 'estimated_hours', 'progress', 'linked_type', 'linked_id',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'estimated_hours' => 'decimal:2',
            'progress' => 'integer',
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

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'task_dependencies', 'task_id', 'depends_on_id')->withTimestamps();
    }
}
