<?php

namespace App\Models\Concerns;

use App\Models\RecordActivity;
use App\Models\RecordChange;
use App\Models\RecordNote;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Auth;

/**
 * Note interne, attività da fare e modifiche ai dati di un record. Vale per
 * qualunque modello (cliente, ticket di un plugin...): chi lo usa eredita le
 * stesse tabelle invece di crearne di proprie.
 */
trait HasRecordTimeline
{
    /**
     * Campi le cui modifiche finiscono nella cronologia. Vuoto = nessuno.
     *
     * @return list<string>
     */
    protected function timelineFields(): array
    {
        return [];
    }

    protected static function bootHasRecordTimeline(): void
    {
        static::updated(function (self $record): void {
            $fields = collect($record->timelineFields())
                ->filter(fn (string $field): bool => $record->wasChanged($field))
                ->mapWithKeys(fn (string $field): array => [$field => [$record->getOriginal($field), $record->getAttribute($field)]])
                ->all();

            if ($fields !== []) {
                $record->fieldChanges()->create(['user_id' => Auth::id(), 'fields' => $fields]);
            }
        });

        // Le relazioni polimorfiche non hanno chiavi esterne: senza questa
        // pulizia le righe resterebbero orfane.
        static::deleted(function (self $record): void {
            $record->notes()->delete();
            $record->activities()->delete();
            $record->fieldChanges()->delete();
        });
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(RecordNote::class, 'subject');
    }

    public function activities(): MorphMany
    {
        return $this->morphMany(RecordActivity::class, 'subject');
    }

    /** La prossima cosa da fare: l'attività aperta con la scadenza più vicina. */
    public function nextActivity(): MorphOne
    {
        return $this->morphOne(RecordActivity::class, 'subject')
            ->ofMany(['due_date' => 'min', 'id' => 'min'], fn ($query) => $query->whereNull('completed_at'));
    }

    public function fieldChanges(): MorphMany
    {
        return $this->morphMany(RecordChange::class, 'subject');
    }
}
