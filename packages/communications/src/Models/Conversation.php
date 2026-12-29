<?php

namespace Modules\Communications\Models;

use App\Models\Customer;
use App\Models\User;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const CHANNELS = [
        'email' => 'Email',
        'internal_note' => 'Nota interna',
        'call_log' => 'Chiamata',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'webhook' => 'Webhook',
    ];

    /** @var list<string> Canali che arrivano da un webhook. */
    public const WEBHOOK_CHANNELS = ['whatsapp', 'telegram', 'webhook'];

    /** @var array<string, string> */
    public const STATUSES = ['open' => 'Aperta', 'pending' => 'In attesa', 'closed' => 'Chiusa'];

    protected $fillable = [
        'channel', 'subject', 'status', 'customer_id', 'assignee_id', 'webhook_id', 'contact_name',
        'contact_address', 'ticket_id', 'is_unread', 'last_message_at',
    ];

    protected function casts(): array
    {
        return ['is_unread' => 'boolean', 'last_message_at' => 'datetime'];
    }

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('sent_at')->orderBy('id');
    }
}
