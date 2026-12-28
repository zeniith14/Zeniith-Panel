<?php

namespace App\Support\Plugins;

use Illuminate\Support\Collection;
use RuntimeException;

class PluginInUseException extends RuntimeException
{
    /**
     * @param  Collection<string, Plugin>  $dependents
     */
    public function __construct(Plugin $plugin, Collection $dependents)
    {
        parent::__construct("Prima disattiva {$dependents->pluck('name')->join(', ', ' e ')}: senza {$plugin->name} non funziona.");
    }
}
