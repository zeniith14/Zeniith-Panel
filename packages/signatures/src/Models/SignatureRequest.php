<?php

namespace Modules\Signatures\Models;

use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SignatureRequest extends Model
{
    public const STATUSES = [
        'pending' => 'In attesa',
        'partially_signed' => 'Firmato in parte',
        'completed' => 'Completata',
        'declined' => 'Rifiutata',
        'cancelled' => 'Annullata',
        'expired' => 'Scaduta',
    ];

    protected $fillable = [
        'code',
        'document_id',
        'document_version_id',
        'customer_id',
        'title',
        'message',
        'status',
        'signing_order',
        'original_sha256',
        'certificate_document_id',
        'expires_at',
        'completed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function certificateDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'certificate_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signers(): HasMany
    {
        return $this->hasMany(SignatureSigner::class)->orderBy('position')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SignatureEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast() && in_array($this->status, ['pending', 'partially_signed'], true);
    }

    public function effectiveStatus(): string
    {
        return $this->isExpired() ? 'expired' : $this->status;
    }

    public function isOpen(): bool
    {
        return in_array($this->effectiveStatus(), ['pending', 'partially_signed'], true);
    }

    /** Prossimo firmatario attivo in modalità sequenziale. */
    public function currentSequentialSigner(): ?SignatureSigner
    {
        return $this->signers()->where('status', 'pending')->first();
    }

    /** @param array<string, mixed>|null $meta */
    public function recordEvent(string $event, string $actor, ?SignatureSigner $signer = null, ?string $ip = null, ?string $userAgent = null, ?array $meta = null): void
    {
        $this->events()->create([
            'signature_signer_id' => $signer?->id,
            'event' => $event,
            'actor' => $actor,
            'ip_address' => $ip,
            'user_agent' => $userAgent ? mb_substr($userAgent, 0, 500) : null,
            'meta' => $meta,
            'occurred_at' => now(),
        ]);
    }
}
