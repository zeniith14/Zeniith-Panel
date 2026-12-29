<?php

namespace Modules\Sales\Models;

use App\Enums\DocumentVersionStatus;
use App\Models\DocumentVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Il link con cui un cliente risponde a una precisa versione di un documento. */
class AcceptanceLink extends Model
{
    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'document_version_id', 'token_hash', 'expires_at', 'revoked_at', 'decision', 'decided_at',
        'signer_name', 'signer_email', 'signer_ip', 'user_agent', 'pdf_sha256', 'created_by_id',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'document_version_id');
    }

    /** Vero se il cliente può ancora aprirlo: né revocato, né scaduto, sulla versione in vigore. */
    public function isReadable(): bool
    {
        return $this->revoked_at === null
            && ($this->decided_at !== null || $this->expires_at->isFuture())
            && $this->version->status === DocumentVersionStatus::Active;
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->decision === self::ACCEPTED => "Accettato da {$this->signer_name} il {$this->decided_at->toDisplayTimezone()->format('d/m/Y H:i')}",
            $this->decision === self::REJECTED => "Rifiutato da {$this->signer_name} il {$this->decided_at->toDisplayTimezone()->format('d/m/Y H:i')}",
            $this->revoked_at !== null => 'Link revocato',
            $this->expires_at->isPast() => 'Link scaduto',
            default => 'In attesa di risposta, scade il '.$this->expires_at->toDisplayTimezone()->format('d/m/Y'),
        };
    }
}
