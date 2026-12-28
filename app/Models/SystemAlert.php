<?php

namespace App\Models;

use Database\Factories\SystemAlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SystemAlert extends Model
{
    /** @use HasFactory<SystemAlertFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id', 'source_type', 'source_id', 'severity',
        'title', 'message', 'status', 'work_order_id', 'detected_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return ['detected_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
