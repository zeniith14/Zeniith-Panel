<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Cambiando il server di un collegamento, la password salvata andrebbe al
 * nuovo indirizzo: chi la modifica deve riscriverla.
 */
class SavedSecret
{
    /**
     * @param  list<string>  $destination  Campi che dicono dove viene spedito il segreto.
     */
    public static function requireWhenMoved(Validator $validator, ?Model $record, string $secret, array $destination): void
    {
        $input = $validator->getData();

        if ($record === null || blank($record->getAttribute($secret)) || filled($input[$secret] ?? null)) {
            return;
        }

        foreach ($destination as $field) {
            if (filled($input[$field] ?? null) && (string) $input[$field] !== (string) $record->getAttribute($field)) {
                $validator->errors()->add($secret, 'Hai cambiato l’indirizzo: scrivi di nuovo la password o il token.');

                return;
            }
        }
    }
}
