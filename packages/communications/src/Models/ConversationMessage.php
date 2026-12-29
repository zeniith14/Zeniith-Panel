<?php

namespace Modules\Communications\Models;

use App\Models\Concerns\HasExternalIdentifiers;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationMessage extends Model
{
    use HasExternalIdentifiers;

    protected $fillable = ['conversation_id', 'channel', 'direction', 'body', 'user_id', 'delivery_status', 'delivery_error', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
