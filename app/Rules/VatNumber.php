<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Forma di una partita IVA: 11 cifre per l'Italia (con o senza "IT"), oppure
 * sigla del paese seguita da 2-13 caratteri per l'estero. Non controlla che esista.
 */
final class VatNumber implements ValidationRule
{
    public static function passes(string $value): bool
    {
        $value = strtoupper(str_replace([' ', '.', '-'], '', $value));

        if (preg_match('/^(IT)?\d{11}$/', $value) === 1) {
            return true;
        }

        return ! str_starts_with($value, 'IT') && preg_match('/^[A-Z]{2}(?=.*\d)[A-Z0-9]{2,13}$/', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::passes((string) $value)) {
            $fail('La partita IVA non è valida: 11 cifre per l’Italia, oppure la sigla del paese seguita dal numero.');
        }
    }
}
