<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Una modifica ai dati di un record: campo => [prima, dopo]. */
class RecordChange extends Model
{
    protected $fillable = ['user_id', 'fields'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
