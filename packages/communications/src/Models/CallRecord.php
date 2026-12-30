<?php

namespace Modules\Communications\Models;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallRecord extends Model
{
    protected $table = 'communication_calls';

    public const DIRECTIONS = [
        'inbound' => 'In entrata',
        'outbound' => 'In uscita',
    ];

    public const STATUSES = [
        'answered' => 'Risposta',
        'missed' => 'Persa',
        'busy' => 'Occupato',
        'voicemail' => 'Segreteria',
    ];

    protected $fillable = [
        'external_id',
        'conversation_id',
        'customer_id',
        'user_id',
        'direction',
        'status',
        'phone',
        'contact_name',
        'extension',
        'duration_seconds',
        'started_at',
        'notes',
        'recording_url',
        'follow_up_done',
        'ticket_id',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'started_at' => 'datetime',
            'follow_up_done' => 'boolean',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function formattedDuration(): string
    {
        $seconds = max(0, (int) $this->duration_seconds);

        return $seconds >= 3600 ? gmdate('H:i:s', $seconds) : gmdate('i:s', $seconds);
    }

    public function needsCallback(): bool
    {
        return $this->direction === 'inbound' && in_array($this->status, ['missed', 'voicemail'], true) && ! $this->follow_up_done;
    }
}
