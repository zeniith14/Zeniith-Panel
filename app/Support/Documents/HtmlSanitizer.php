<?php

namespace App\Support\Documents;

/**
 * Sanitizzazione allowlist dell'HTML dei template prima della conversione in
 * PDF: niente script, iframe, handler on*, stili esterni o URL javascript:.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = '<p><br><strong><b><em><i><u><h1><h2><h3><h4><ul><ol><li><table><thead><tbody><tr><th><td><span><div><hr>';

    public function sanitize(string $html): string
    {
        // strip_tags lascia il contenuto di <script>/<style>: lo rimuoviamo prima.
        $html = preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
        $html = strip_tags($html, self::ALLOWED_TAGS);
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';
        $html = preg_replace('/\s+(href|src)\s*=\s*("|\')?\s*(javascript|data):[^"\'>\s]*("|\')?/i', '', $html) ?? '';

        return $html;
    }
}
