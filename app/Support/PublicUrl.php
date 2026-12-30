<?php

namespace App\Support;

/**
 * Indirizzo di un link che esce dal pannello (email): segue APP_URL e non
 * l'intestazione Host della richiesta, che chi chiama può falsificare. Con
 * APP_URL locale resta il comportamento di Laravel (accesso da IP della rete).
 */
final class PublicUrl
{
    /** @param string $path percorso senza dominio, es. quello di route(..., false) */
    public static function to(string $path): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return in_array(parse_url($base, PHP_URL_HOST), [null, false, 'localhost', '127.0.0.1'], true)
            ? url($path)
            : $base.'/'.ltrim($path, '/');
    }
}
