<?php

namespace Modules\Forum\Models;

use Illuminate\Database\Eloquent\Model;

class Reply extends Model
{
    protected $table = 'forum_replies';

    protected $fillable = ['topic_id', 'body', 'author_name', 'user_id', 'is_approved'];

    protected function casts(): array
    {
        return ['is_approved' => 'boolean'];
    }
}
