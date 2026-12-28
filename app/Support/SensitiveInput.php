<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Oscura password, token e chiavi nei dati di una richiesta, così non
 * compaiono nella pagina di errore di debug.
 */
class SensitiveInput
{
    private const PATTERN = '/password|passwd|secret|token|api_?key/i';

    public static function mask(Request $request): void
    {
        $request->query->replace(self::maskArray($request->query->all()));
        $request->request->replace(self::maskArray($request->request->all()));

        if ($request->isJson()) {
            $request->json()->replace(self::maskArray($request->json()->all()));
        }
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function maskArray(array $values): array
    {
        foreach ($values as $key => $value) {
            if (preg_match(self::PATTERN, (string) $key) === 1) {
                $values[$key] = '********';
            } elseif (is_array($value)) {
                $values[$key] = self::maskArray($value);
            }
        }

        return $values;
    }
}
