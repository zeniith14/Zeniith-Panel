<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Dal nome di una nazione, come si scrive nelle sedi, alla sigla ISO a due lettere. */
final class CountryCode
{
    private const NAMES = [
        'italia' => 'IT', 'italy' => 'IT', 'san marino' => 'SM', 'citta del vaticano' => 'VA', 'vaticano' => 'VA',
        'svizzera' => 'CH', 'francia' => 'FR', 'germania' => 'DE', 'austria' => 'AT', 'spagna' => 'ES',
        'portogallo' => 'PT', 'belgio' => 'BE', 'paesi bassi' => 'NL', 'olanda' => 'NL', 'lussemburgo' => 'LU',
        'irlanda' => 'IE', 'regno unito' => 'GB', 'danimarca' => 'DK', 'svezia' => 'SE', 'norvegia' => 'NO',
        'finlandia' => 'FI', 'polonia' => 'PL', 'repubblica ceca' => 'CZ', 'slovacchia' => 'SK', 'slovenia' => 'SI',
        'croazia' => 'HR', 'ungheria' => 'HU', 'romania' => 'RO', 'bulgaria' => 'BG', 'grecia' => 'GR',
        'albania' => 'AL', 'malta' => 'MT', 'cipro' => 'CY', 'estonia' => 'EE', 'lettonia' => 'LV', 'lituania' => 'LT',
        'stati uniti' => 'US', 'cina' => 'CN',
    ];

    /** Vuoto vale Italia; null se la nazione non si riconosce. */
    public static function iso(?string $country): ?string
    {
        $country = trim((string) $country);

        if ($country === '') {
            return 'IT';
        }

        if (preg_match('/^[A-Za-z]{2}$/', $country) === 1) {
            return strtoupper($country);
        }

        return self::NAMES[Str::lower(Str::ascii($country))] ?? null;
    }
}
