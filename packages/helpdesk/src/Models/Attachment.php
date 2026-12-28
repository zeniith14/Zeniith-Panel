<?php

namespace Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    protected $table = 'helpdesk_attachments';

    protected $fillable = ['message_id', 'path', 'original_name', 'mime_type', 'size_bytes'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
