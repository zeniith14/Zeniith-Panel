<?php

namespace App\Support;

/** "80.00000000" → "80.00", "1.0000" → "1": per i campi di un modulo. */
final class Decimal
{
    public static function plain(string|int|float|null $value, int $minDecimals = 0): string
    {
        $value = (string) $value;

        if (! str_contains($value, '.')) {
            return $minDecimals > 0 && $value !== '' ? $value.'.'.str_repeat('0', $minDecimals) : $value;
        }

        [$whole, $decimals] = explode('.', $value, 2);
        $decimals = str_pad(rtrim($decimals, '0'), $minDecimals, '0');

        return $decimals === '' ? $whole : "{$whole}.{$decimals}";
    }
}
