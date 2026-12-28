<?php

namespace App\Services\Documents;

use RuntimeException;

class MissingPlaceholderDataException extends RuntimeException
{
    /**
     * @param  list<string>  $missing  Placeholder obbligatori senza valore.
     * @param  list<string>  $unknown  Tag presenti nel template ma non registrati/attivi.
     */
    public function __construct(public readonly array $missing, public readonly array $unknown = [])
    {
        $parts = [];
        if ($missing !== []) {
            $parts[] = 'dati mancanti: '.implode(', ', $missing);
        }
        if ($unknown !== []) {
            $parts[] = 'placeholder sconosciuti: '.implode(', ', $unknown);
        }

        parent::__construct('Template non compilabile ('.implode('; ', $parts).').');
    }
}
