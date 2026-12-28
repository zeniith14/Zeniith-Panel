<?php

namespace App\Support\Sequences;

use App\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

/**
 * Assegna i codici visibili (clienti, preventivi, fatture, ticket).
 *
 * La riga della numerazione resta bloccata fino alla fine della transazione:
 * due richieste contemporanee si mettono in fila e non ricevono mai lo stesso
 * numero. Se chi chiama apre la transazione e poi fallisce, anche il
 * contatore torna indietro e non resta un buco.
 */
final class SequenceGenerator
{
    public function __construct(private readonly SequenceRegistry $registry) {}

    public function next(string $key): string
    {
        $definition = $this->registry->get($key);

        return DB::transaction(function () use ($definition): string {
            $sequence = $this->locked($definition);
            [$number, $code] = $this->firstFree($definition, $sequence);

            $sequence->update([
                ...DocumentSequence::periodColumns($sequence->reset_policy),
                'next_number' => $number + 1,
                'last_code' => $code,
                'last_used_at' => now(),
            ]);

            return $code;
        });
    }

    /** Il codice che verrebbe assegnato adesso, senza riservarlo. */
    public function preview(string $key): string
    {
        $definition = $this->registry->get($key);

        return $this->firstFree($definition, $this->settings($definition))[1];
    }

    /** Le impostazioni attuali, create con i valori di partenza se mancano. */
    public function settings(SequenceDefinition $definition): DocumentSequence
    {
        return DocumentSequence::query()->where('entity_type', $definition->key)->first() ?? $this->create($definition);
    }

    /** Vero se un codice di questa numerazione si può cambiare a mano. */
    public function isEditable(string $key): bool
    {
        return $this->settings($this->registry->get($key))->is_editable;
    }

    /** Come settings(), ma nessun altro può assegnare codici fino alla fine della transazione. */
    public function locked(SequenceDefinition $definition): DocumentSequence
    {
        $this->settings($definition);

        return DocumentSequence::query()->where('entity_type', $definition->key)->lockForUpdate()->sole();
    }

    private function create(SequenceDefinition $definition): DocumentSequence
    {
        DocumentSequence::query()->insertOrIgnore([
            'entity_type' => $definition->key,
            'prefix' => $definition->prefix,
            'pattern' => $definition->format,
            'padding' => $definition->digits,
            'reset_policy' => $definition->reset->value,
            ...DocumentSequence::periodColumns($definition->reset),
            'is_editable' => $definition->isEditable,
            'next_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DocumentSequence::query()->where('entity_type', $definition->key)->lockForUpdate()->sole();
    }

    /**
     * Salta i codici già presenti, per esempio quelli scritti a mano.
     *
     * @return array{int, string}
     */
    private function firstFree(SequenceDefinition $definition, DocumentSequence $sequence): array
    {
        $number = $sequence->upcomingNumber();

        // La lettura con blocco vede anche i codici salvati da altri dopo
        // l'inizio di questa transazione (serve su MySQL).
        while ($definition->model::query()->where($definition->column, $sequence->codeFor($number))->lockForUpdate()->value('id') !== null) {
            $number++;
        }

        return [$number, $sequence->codeFor($number)];
    }
}
