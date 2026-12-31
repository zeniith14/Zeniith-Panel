<?php

namespace Modules\Ai\Support;

/**
 * Toglie i recapiti riconoscibili prima di mandare un testo fuori. È una
 * riduzione, non un'anonimizzazione: nomi e indirizzi restano.
 */
class Redactor
{
    private const PATTERNS = [
        '/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}/u' => '[email]',
        '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]){11,30}\b/' => '[IBAN]',
        '/\b[A-Z]{6}\d{2}[A-EHLMPR-T]\d{2}[A-Z]\d{3}[A-Z]\b/i' => '[codice fiscale]',
        // Numeri italiani (fissi 0…, mobili 3…) o con prefisso internazionale.
        // I punti non separano: un indirizzo IP non è un telefono.
        '/(?<![\w.\-\/])(?:(?:\+|00)\d{1,3}[ \-]?)?[03]\d(?:[ \-\/]?\d){6,9}(?![\w\-\/]|\.\d)/' => '[telefono]',
    ];

    public function redact(string $text): string
    {
        return preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text) ?? '';
    }
}
