<?php

namespace Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Ai\Support\Destination;

/** Una sola riga: il collegamento scelto per tutto il pannello. */
class AiSetting extends Model
{
    protected $table = 'ai_settings';

    protected $fillable = ['provider', 'url', 'model', 'api_key', 'timeout', 'instructions', 'consented_destination', 'consented_by_id', 'consented_at'];

    protected $hidden = ['api_key'];

    protected $attributes = ['timeout' => 180];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'timeout' => 'integer', 'consented_at' => 'datetime'];
    }

    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? new self;
    }

    public function destination(): ?Destination
    {
        return $this->provider === null ? null : new Destination($this->provider, $this->url, (string) $this->model);
    }

    /** Configurato e, se i dati escono dal server, con l'invio accettato. */
    public function isUsable(): bool
    {
        $destination = $this->destination();

        return $destination !== null
            && filled($this->model)
            && (! $destination->provider()->needsKey() || filled($this->api_key))
            && (! $destination->isExternal() || $this->consented_destination === $destination->identifier());
    }
}
