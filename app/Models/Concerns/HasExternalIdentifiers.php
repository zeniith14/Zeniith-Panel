<?php

namespace App\Models\Concerns;

use App\Models\ExternalIdentifier;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasExternalIdentifiers
{
    protected static function bootHasExternalIdentifiers(): void
    {
        // La relazione polimorfica non ha una chiave esterna che pulisca da sola.
        static::deleted(fn (self $record) => $record->externalIdentifiers()->delete());
    }

    public function externalIdentifiers(): MorphMany
    {
        return $this->morphMany(ExternalIdentifier::class, 'entity');
    }

    /** Il codice di questo record nel programma indicato, se è collegato. */
    public function getExternalId(string $provider): ?string
    {
        return $this->externalIdentifiers->firstWhere('provider', $provider)?->external_code;
    }

    /** @param array<string, mixed> $attributes */
    public function setExternalId(string $provider, string $code, array $attributes = []): ExternalIdentifier
    {
        $identifier = $this->externalIdentifiers()->updateOrCreate(['provider' => $provider], ['external_code' => $code, ...$attributes]);
        $this->unsetRelation('externalIdentifiers');

        return $identifier;
    }
}
