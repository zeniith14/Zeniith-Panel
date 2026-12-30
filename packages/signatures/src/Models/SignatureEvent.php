<?php

namespace Modules\Signatures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignatureEvent extends Model
{
    public $timestamps = false;

    public const LABELS = [
        'created' => 'Richiesta creata',
        'sent' => 'Invito inviato',
        'viewed' => 'Documento aperto dal firmatario',
        'signed' => 'Firma apposta',
        'declined' => 'Firma rifiutata',
        'reminded' => 'Sollecito inviato',
        'cancelled' => 'Richiesta annullata',
        'completed' => 'Firma completata e certificato generato',
    ];

    protected $fillable = [
        'signature_request_id',
        'signature_signer_id',
        'event',
        'actor',
        'ip_address',
        'user_agent',
        'meta',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(SignatureRequest::class, 'signature_request_id');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(SignatureSigner::class, 'signature_signer_id');
    }
}
