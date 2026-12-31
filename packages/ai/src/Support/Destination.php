<?php

namespace Modules\Ai\Support;

/** Dove finiscono i testi: serve a sapere se escono dalla rete di chi usa il pannello. */
final readonly class Destination
{
    public function __construct(private string $providerName, private ?string $url, private string $model) {}

    public function provider(): Provider
    {
        return Provider::from($this->providerName);
    }

    public function url(): string
    {
        return rtrim($this->provider()->fixedUrl() ?? (string) $this->url, '/');
    }

    public function isExternal(): bool
    {
        if ($this->provider()->fixedUrl() !== null) {
            return true;
        }

        // Ollama gira anche modelli ospitati da terzi ("nome:cloud"): il
        // server è in casa, ma i testi no.
        return preg_match('/[:\-]cloud$/i', $this->model) === 1 || ! self::isLocalHost((string) parse_url($this->url(), PHP_URL_HOST));
    }

    /** Ciò per cui vale l'accettazione: cambiandolo va ripetuta. */
    public function identifier(): string
    {
        return $this->providerName.'|'.$this->url();
    }

    /**
     * Indirizzi privati e nomi che esistono solo nella rete locale. Un dominio
     * pubblico vale come esterno anche se puntasse in casa.
     */
    private static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        return $host !== '' && (! str_contains($host, '.') || preg_match('/\.(local|lan|internal|home\.arpa|localhost)$/', $host) === 1);
    }
}
