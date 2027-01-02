<?php

namespace App\Models;

use Database\Factories\InterventionReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterventionReport extends Model
{
    /** @use HasFactory<InterventionReportFactory> */
    use HasFactory;

    protected $fillable = [
        'work_order_id',
        'document_id',
        'summary',
        'details',
        'technician_signature',
        'customer_signature',
        'customer_signature_image',
        'include_notes',
        'qr_payload',
        'status',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'include_notes' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
