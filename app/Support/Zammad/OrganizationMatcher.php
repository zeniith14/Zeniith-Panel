<?php

namespace App\Support\Zammad;

use Illuminate\Support\Str;

/**
 * Regole con cui un cliente del gestionale viene abbinato a
 * un'Organizzazione già presente su Zammad, per non creare duplicati.
 *
 * "Esatta" = stessa chiave normalizzata (maiuscole, accenti, punteggiatura,
 * forma giuridica e ordine delle parole ignorati: "Alfanet s.r.l" = "Alfanet SRL", "A.B.C." = "ABC").
 * "Simile" = una chiave contiene l'altra o sono quasi uguali: mai collegata
 * in automatico, va decisa a mano.
 */
class OrganizationMatcher
{
    private const LEGAL_FORMS = ['srl', 'srls', 'spa', 'snc', 'sas', 'sapa', 'scarl', 'ss'];

    private const SIMILARITY_THRESHOLD = 85.0;

    public static function key(string $name): string
    {
        $clean = Str::of(Str::ascii($name))
            ->lower()
            ->replaceMatches("/[.'’]/", '')
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->explode(' ')
            ->reject(fn (string $token): bool => $token === '' || in_array($token, self::LEGAL_FORMS, true))
            ->sort()
            ->values();

        return $clean->implode(' ');
    }

    /**
     * @param  list<array<string, mixed>>  $organizations
     * @return array{exact: list<array<string, mixed>>, similar: list<array<string, mixed>>}
     */
    public static function match(string $name, array $organizations): array
    {
        $key = self::key($name);
        $exact = [];
        $similar = [];

        if ($key === '') {
            return ['exact' => [], 'similar' => []];
        }

        foreach ($organizations as $organization) {
            if (! isset($organization['id'], $organization['name'])) {
                continue;
            }

            $candidate = self::key((string) $organization['name']);

            if ($candidate === '') {
                continue;
            }

            if ($candidate === $key) {
                $exact[] = $organization;
            } elseif (self::isSimilar($key, $candidate)) {
                $similar[] = $organization;
            }
        }

        return ['exact' => $exact, 'similar' => $similar];
    }

    private static function isSimilar(string $a, string $b): bool
    {
        $tokensA = explode(' ', $a);
        $tokensB = explode(' ', $b);

        if (array_diff($tokensA, $tokensB) === [] || array_diff($tokensB, $tokensA) === []) {
            return true;
        }

        similar_text($a, $b, $percent);

        return $percent >= self::SIMILARITY_THRESHOLD;
    }
}
