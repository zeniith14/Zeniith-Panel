<?php

namespace App\Support\Plugins;

use Illuminate\Queue\Events\JobProcessing;
use RuntimeException;

/**
 * Un lavoro accodato prima di spegnere il suo plugin non va eseguito, ma
 * nemmeno perso: finisce tra quelli falliti, da cui si può rilanciare con
 * "php artisan queue:retry" dopo aver riattivato il plugin.
 */
class HoldJobsOfDisabledPlugins
{
    public function __construct(private readonly PluginRepository $plugins) {}

    public function handle(JobProcessing $event): void
    {
        $class = $event->job->resolveQueuedJobClass();
        $plugin = $this->plugins->disabled()->first(fn (Plugin $plugin): bool => $plugin->owns($class));

        if ($plugin === null) {
            return;
        }

        // Non $job->fail(): chiamerebbe il failed() del job, cioè codice del
        // plugin spento, che segnerebbe come errore dati ancora validi.
        app('queue.failer')->log(
            $event->connectionName,
            $event->job->getQueue(),
            $event->job->getRawBody(),
            new RuntimeException("Il plugin {$plugin->name} è disattivato."),
        );
        $event->job->delete();
    }
}
