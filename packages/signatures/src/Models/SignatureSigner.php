<?php

namespace Modules\Signatures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatureSigner extends Model
{
    public const STATUSES = [
        'pending' => 'In attesa',
        'signed' => 'Firmato',
        'declined' => 'Rifiutato',
    ];

    protected $fillable = [
        'signature_request_id',
        'position',
        'name',
        'email',
        'role_label',
        'token_hash',
        'status',
        'signature_type',
        'signature_data',
        'signed_at',
        'declined_at',
        'decline_reason',
        'signer_ip',
        'signer_user_agent',
        'consent_text',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'signed_at' => 'datetime',
            'declined_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    public function canSignNow(): bool
    {
        if ($this->status !== 'pending' || ! $this->request->isOpen()) {
            return false;
        }

        if ($this->request->signing_order === 'sequential') {
            return $this->request->currentSequentialSigner()?->id === $this->id;
        }

        return true;
    }
}
