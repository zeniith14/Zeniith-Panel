<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Scrive/aggiorna coppie chiave=valore nel file .env, senza toccare il
 * resto del file (commenti, ordine, righe vuote). Usato dal wizard di
 * installazione (vedi InstallController) per salvare la configurazione del
 * database scelta dall'utente senza che debba mai aprire un editor di
 * testo - l'obiettivo esplicito è che l'installazione sia possibile
 * interamente da browser.
 */
class EnvFileWriter
{
    /**
     * @param  array<string, string|int|null>  $values
     */
    public static function set(array $values): void
    {
        $path = base_path('.env');
        $content = is_file($path) ? file_get_contents($path) : '';

        foreach ($values as $key => $value) {
            $value = (string) $value;
            $line = $key.'='.self::quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            if (preg_match($pattern, $content) === 1) {
                // Con preg_replace un "$1" o "\1" dentro la password verrebbe interpretato.
                $content = preg_replace_callback($pattern, fn (): string => $line, $content);
            } else {
                $content = rtrim($content, "\n")."\n".$line."\n";
            }

            // Senza questo, env()/config() nella stessa request vedrebbero
            // ancora il vecchio valore letto all'avvio: il resto del wizard
            // (test connessione, migrazioni) deve poter usare subito la
            // configurazione appena scritta, senza un riavvio di php-fpm.
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        file_put_contents($path, $content);
    }

    private static function quote(string $value): string
    {
        if (preg_match('/[\r\n\x00]/', $value) === 1) {
            throw new InvalidArgumentException('Un valore del file .env non può andare a capo.');
        }

        if ($value === '' || preg_match('/[\s#"\'$\\\\]/', $value) === 1) {
            // "$" va protetto, altrimenti "${APP_KEY}" verrebbe sostituito in lettura.
            return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
        }

        return $value;
    }
}
