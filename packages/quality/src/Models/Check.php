<?php

namespace Modules\Quality\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Check extends Model
{
    protected $table = 'quality_checks';

    protected $fillable = ['quality_point_id', 'reference', 'result', 'note', 'checked_by_id', 'checked_at'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(Point::class, 'quality_point_id');
    }
}
