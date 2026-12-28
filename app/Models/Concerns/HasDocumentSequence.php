<?php

namespace App\Models\Concerns;

use App\Support\Sequences\SequenceGenerator;
use App\Support\Sequences\SequenceRegistry;

/**
 * Alla creazione assegna il prossimo codice della numerazione, se non è stato
 * scritto a mano. Il codice è solo un'etichetta: le relazioni usano sempre l'id.
 */
trait HasDocumentSequence
{
    /** Chiave della numerazione, o null se questo record non ne ha una. */
    abstract protected function sequenceKey(): ?string;

    protected static function bootHasDocumentSequence(): void
    {
        static::creating(function (self $record): void {
            $key = $record->sequenceKey();
            if ($key === null) {
                return;
            }

            $column = app(SequenceRegistry::class)->get($key)->column;
            if (blank($record->getAttribute($column))) {
                $record->setAttribute($column, app(SequenceGenerator::class)->next($key));
            }
        });
    }
}
