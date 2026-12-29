<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentShareLink extends Model
{
    protected $fillable = ['document_id', 'token_hash', 'password', 'expires_at', 'revoked_at', 'downloads', 'last_downloaded_at', 'created_by'];

    protected $hidden = ['password', 'token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_downloaded_at' => 'datetime', 'password' => 'hashed'];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at?->isFuture() === true;
    }
}
