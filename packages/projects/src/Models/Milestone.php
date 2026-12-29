<?php

namespace Modules\Projects\Models;

use Illuminate\Database\Eloquent\Model;

class Milestone extends Model
{
    protected $table = 'project_milestones';

    protected $fillable = ['project_id', 'name', 'due_date'];

    protected function casts(): array
    {
        return ['due_date' => 'immutable_date'];
    }
}
