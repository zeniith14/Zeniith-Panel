<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Forma di un codice fiscale: 16 caratteri per le persone (anche con omocodia)
 * o 11 cifre per società ed enti.
 */
final class FiscalCode implements ValidationRule
{
    public static function passes(string $value): bool
    {
        $digit = '[0-9LMNPQRSTUV]';

        return preg_match("/^(\d{11}|[A-Z]{6}{$digit}{2}[ABCDEHLMPRST]{$digit}{2}[A-Z]{$digit}{3}[A-Z])$/i", $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::passes((string) $value)) {
            $fail('Il codice fiscale non è valido: 16 caratteri per le persone, 11 cifre per le società.');
        }
    }
}
