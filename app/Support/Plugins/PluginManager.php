<?php

namespace App\Support\Plugins;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Attiva e disattiva i plugin. Disattivare toglie solo il plugin dal
 * caricamento: tabelle, dati e permessi assegnati restano, e tornano come
 * prima quando lo si riattiva.
 */
class PluginManager
{
    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly PluginState $state,
    ) {}

    /** Attiva il plugin insieme a quelli da cui dipende. */
    public function enable(string $package): void
    {
        $this->locked(fn () => $this->activate([...$this->plugins->enabled()->keys()->all(), $package]));
    }

    /**
     * @throws PluginInUseException se un altro plugin attivo dipende da questo.
     */
    public function disable(string $package): void
    {
        $this->locked(function () use ($package): void {
            $dependents = $this->plugins->enabledDependents($package);

            if ($dependents->isNotEmpty()) {
                throw new PluginInUseException($this->plugins->all()->get($package), $dependents);
            }

            $this->state->save($this->plugins->enabled()->except($package)->keys()->all());
            $this->refreshRuntime();
        });
    }

    /**
     * Imposta l'elenco completo dei plugin attivi (wizard di installazione).
     *
     * @param  list<string>  $packages
     */
    public function enableOnly(array $packages): void
    {
        $this->locked(fn () => $this->activate($packages));
    }

    /**
     * @param  list<string>  $packages
     */
    private function activate(array $packages): void
    {
        $packages = $this->plugins->withRequirements($packages);
        $paths = $this->plugins->all()->only($packages)
            ->map(fn (Plugin $plugin): string => $plugin->migrationsPath())
            ->filter(fn (string $path): bool => is_dir($path))
            ->values()
            ->all();

        // Prima le tabelle, poi lo stato: se una migrazione fallisce il
        // plugin resta spento invece di rompere ogni pagina. I percorsi sono
        // espliciti perché il provider di un plugin spento non è registrato.
        if ($paths !== []) {
            set_time_limit(180);
            Artisan::call('migrate', ['--path' => $paths, '--realpath' => true, '--force' => true]);
        }

        $this->state->save($packages);
        Artisan::call('db:seed', ['--class' => 'PermissionSeeder', '--force' => true]);
        $this->refreshRuntime();
    }

    /**
     * Rotte e configurazione in cache contengono quelle dei plugin; la coda
     * è un processo che resta acceso e va fatto ripartire.
     */
    private function refreshRuntime(): void
    {
        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Artisan::call('queue:restart');
    }

    /**
     * @param  callable(): void  $callback
     *
     * @throws LockTimeoutException
     */
    private function locked(callable $callback): void
    {
        Cache::store('file')->lock('plugins', 180)->block(30, $callback);
    }
}
