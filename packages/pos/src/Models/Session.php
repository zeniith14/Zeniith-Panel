<?php

namespace Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Session extends Model
{
    protected $table = 'pos_sessions';

    protected $fillable = ['register_id', 'opened_by_id', 'opening_cash', 'counted_cash', 'expected_cash', 'closed_at'];

    protected function casts(): array
    {
        return ['opening_cash' => 'decimal:2', 'counted_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'closed_at' => 'datetime'];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
