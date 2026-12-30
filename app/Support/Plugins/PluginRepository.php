<?php

namespace App\Support\Plugins;

use Illuminate\Support\Collection;

/**
 * Elenco dei plugin installati e di quelli attivi.
 */
class PluginRepository
{
    /** @var Collection<string, Plugin>|null */
    private ?Collection $plugins = null;

    /**
     * @param  array<string, string>  $paths  Cartella di ogni plugin, per nome del pacchetto.
     */
    public function __construct(private readonly array $paths, private readonly PluginState $state) {}

    /**
     * @return Collection<string, Plugin>
     */
    public function all(): Collection
    {
        return $this->plugins ??= collect($this->paths)
            ->map(fn (string $path, string $package): Plugin => $this->read($package, $path))
            ->sortBy(fn (Plugin $plugin): string => $plugin->name);
    }

    /**
     * @return Collection<string, Plugin> Quelli che si attivano dalla pagina Plugin e dal passo 2 del wizard.
     */
    public function selectable(): Collection
    {
        return $this->all()->reject(fn (Plugin $plugin): bool => $plugin->isChosenWithDatabase());
    }

    /**
     * @return Collection<string, Plugin> Quelli che si scelgono insieme al database.
     */
    public function connectors(): Collection
    {
        return $this->all()->filter(fn (Plugin $plugin): bool => $plugin->isChosenWithDatabase());
    }

    /**
     * @return Collection<string, Plugin>
     */
    public function enabled(): Collection
    {
        return $this->all()->filter(fn (Plugin $plugin): bool => $this->isEnabled($plugin->package));
    }

    /**
     * @return Collection<string, Plugin>
     */
    public function disabled(): Collection
    {
        return $this->all()->reject(fn (Plugin $plugin): bool => $this->isEnabled($plugin->package));
    }

    public function isEnabled(string $package): bool
    {
        $enabled = $this->state->enabled();

        if (! isset($this->paths[$package])) {
            return false;
        }

        // Nessuna scelta salvata: restano spenti quelli che il loro
        // plugin.json non attiva di default.
        return $enabled === null ? $this->all()->get($package)->isDefault : in_array($package, $enabled, true);
    }

    /**
     * Il plugin richiesto e tutti quelli da cui dipende, anche indirettamente.
     *
     * @param  list<string>  $packages
     * @return list<string>
     */
    public function withRequirements(array $packages): array
    {
        $resolved = [];

        while ($packages !== []) {
            $package = array_shift($packages);

            if (! in_array($package, $resolved, true) && $this->all()->has($package)) {
                $resolved[] = $package;
                array_push($packages, ...$this->all()->get($package)->requires);
            }
        }

        return $resolved;
    }

    /**
     * @return Collection<string, Plugin> Plugin attivi che smetterebbero di funzionare senza quello indicato.
     */
    public function enabledDependents(string $package): Collection
    {
        return $this->enabled()->filter(fn (Plugin $plugin): bool => $plugin->package !== $package
            && in_array($package, $this->withRequirements([$plugin->package]), true));
    }

    private function read(string $package, string $path): Plugin
    {
        $plugin = json_decode((string) file_get_contents($path.'/plugin.json'), true, flags: JSON_THROW_ON_ERROR);
        $composer = json_decode((string) file_get_contents($path.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

        return new Plugin(
            package: $package,
            path: $path,
            name: $plugin['name'],
            description: $plugin['description'],
            icon: $plugin['icon'] ?? 'box',
            isDefault: $plugin['default'] ?? false,
            // Le dipendenze stanno già in composer.json: qui restano solo
            // quelle verso altri plugin.
            requires: array_values(array_intersect(array_keys($composer['require'] ?? []), array_keys($this->paths))),
            namespaces: array_values(array_diff(array_keys($composer['autoload']['psr-4'] ?? []), ['Database\\Factories\\'])),
            permissions: $plugin['permissions'] ?? [],
            menu: $plugin['menu'] ?? [],
            databases: $plugin['databases'] ?? [],
            roles: $plugin['roles'] ?? [],
            area: $plugin['area'] ?? null,
        );
    }
}
