<?php

namespace Modules\Todo\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $table = 'todo_tasks';

    protected $fillable = ['user_id', 'created_by_id', 'title', 'notes', 'due_on', 'is_important', 'done_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'is_important' => 'boolean', 'done_at' => 'datetime', 'user_id' => 'integer', 'created_by_id' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
