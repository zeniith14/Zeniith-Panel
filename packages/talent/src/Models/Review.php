<?php

namespace Modules\Talent\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $table = 'talent_reviews';

    protected $fillable = ['user_id', 'reviewer_id', 'due_on', 'self_assessment', 'feedback', 'goals', 'closed_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'closed_at' => 'datetime', 'user_id' => 'integer', 'reviewer_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
