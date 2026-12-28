<?php

namespace App\Support\Plugins;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Env;

/**
 * Quali plugin sono attivi, in un file JSON e non nel database: la scelta va
 * letta prima che i provider vengano registrati, quando il database può non
 * essere ancora configurato (wizard) o raggiungibile.
 *
 * Se il file non esiste sono attivi tutti i plugin installati: è il caso di
 * un'installazione nata prima di questa scelta, che non deve cambiare.
 */
class PluginState
{
    public function __construct(private readonly string $path) {}

    public static function forStorage(string $storagePath): self
    {
        return new self(Env::get('PANEL_PLUGINS_FILE') ?: $storagePath.'/app/plugins.json');
    }

    /**
     * @return list<string>|null Nomi dei pacchetti attivi, null se la scelta non è mai stata fatta.
     */
    public function enabled(): ?array
    {
        return $this->read('enabled');
    }

    /**
     * @return list<string>|null Collegamenti scelti con il database, finché il wizard non arriva alla scelta dei plugin.
     */
    public function pendingConnectors(): ?array
    {
        return $this->read('connectors');
    }

    /**
     * @param  list<string>  $packages
     */
    public function save(array $packages): void
    {
        $this->write(['enabled' => array_values($packages)]);
    }

    /**
     * Passo 1 del wizard: i plugin restano da scegliere (enabled() è null).
     *
     * @param  list<string>  $packages
     */
    public function savePendingConnectors(array $packages): void
    {
        $this->write(['connectors' => array_values($packages)]);
    }

    public function forget(): void
    {
        (new Filesystem)->delete($this->path);
    }

    /** @return list<string>|null */
    private function read(string $key): ?array
    {
        if (! is_file($this->path)) {
            return null;
        }

        $content = json_decode((string) file_get_contents($this->path), true);

        return is_array($content[$key] ?? null) ? array_values($content[$key]) : null;
    }

    /** @param array<string, list<string>> $content */
    private function write(array $content): void
    {
        $files = new Filesystem;
        $files->ensureDirectoryExists(dirname($this->path));
        $files->replace($this->path, json_encode(
            $content,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
    }
}
