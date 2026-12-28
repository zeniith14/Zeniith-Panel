<?php

namespace App\Support\Plugins;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\PackageManifest;

/**
 * Esclude i plugin spenti dal caricamento automatico dei pacchetti: senza il
 * loro ServiceProvider non esistono rotte, viste, migrazioni né relazioni.
 * Vale per qualunque plugin, che non deve fare nessun controllo da sé.
 */
class PluginPackageManifest extends PackageManifest
{
    public function __construct(Filesystem $files, string $basePath, string $manifestPath, private readonly PluginState $state)
    {
        parent::__construct($files, $basePath, $manifestPath);
    }

    /**
     * @param  string  $key
     * @return array<int|string, mixed>
     */
    public function config($key): array
    {
        $enabled = $this->state->enabled();

        return collect($this->getManifest())
            ->reject(fn (array $configuration, string $package): bool => $this->isPlugin($package)
                && ! ($enabled === null ? $this->isDefault($package) : in_array($package, $enabled, true)))
            ->flatMap(fn (array $configuration): array => (array) ($configuration[$key] ?? []))
            ->filter()
            ->all();
    }

    /**
     * @return array<string, string> Cartella di ogni plugin installato, per nome del pacchetto.
     */
    public function pluginPaths(): array
    {
        return collect(array_keys($this->getManifest()))
            ->filter($this->isPlugin(...))
            ->mapWithKeys(fn (string $package): array => [$package => realpath($this->vendorPath.'/'.$package)])
            ->all();
    }

    private function isDefault(string $package): bool
    {
        $plugin = json_decode((string) file_get_contents($this->vendorPath.'/'.$package.'/plugin.json'), true);

        return (bool) ($plugin['default'] ?? false);
    }

    private function isPlugin(string $package): bool
    {
        return is_file($this->vendorPath.'/'.$package.'/plugin.json');
    }
}
