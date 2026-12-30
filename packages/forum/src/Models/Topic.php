<?php

namespace Modules\Forum\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Topic extends Model
{
    protected $table = 'forum_topics';

    protected $fillable = ['title', 'body', 'author_name', 'user_id', 'is_approved', 'is_closed', 'solution_id'];

    protected function casts(): array
    {
        return ['is_approved' => 'boolean', 'is_closed' => 'boolean', 'solution_id' => 'integer'];
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Reply::class)->orderBy('id');
    }
}
