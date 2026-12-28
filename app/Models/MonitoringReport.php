<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'period_start',
        'period_end',
        'status',
        'content',
        'source_data',
        'html',
        'edited_at',
        'prepared_by',
        'approved_by',
        'sent_by',
        'prepared_at',
        'approved_at',
        'sent_at',
        'sent_to',
        'scheduled_send_at',
        'scheduled_send_format',
        'auto_send_authorized_by',
        'auto_send_authorized_at',
        'last_send_error',
        'archive_error',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'content' => 'array',
            'source_data' => 'array',
            'edited_at' => 'datetime',
            'prepared_at' => 'datetime',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
            'scheduled_send_at' => 'datetime',
            'auto_send_authorized_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
