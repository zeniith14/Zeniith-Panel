<?php

namespace Modules\Helpdesk\Support;

class Contact
{
    /** Le anagrafiche importate a volte hanno più indirizzi nello stesso campo. */
    public static function firstEmail(?string $value): ?string
    {
        return self::emails($value)[0] ?? null;
    }

    /** @return list<string> */
    public static function emails(?string $value): array
    {
        return array_values(array_filter(
            preg_split('/[\s,;]+/', (string) $value) ?: [],
            fn (string $candidate): bool => filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }
}
