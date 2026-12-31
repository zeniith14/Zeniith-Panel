<?php

namespace Modules\Ai\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRequest extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_requests';

    protected $fillable = ['user_id', 'feature', 'provider', 'model', 'external', 'record_type', 'record_id', 'characters', 'succeeded', 'duration_ms'];

    protected function casts(): array
    {
        return ['external' => 'boolean', 'succeeded' => 'boolean', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
