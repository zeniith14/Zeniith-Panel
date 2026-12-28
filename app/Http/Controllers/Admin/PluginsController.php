<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Plugins\Plugin;
use App\Support\Plugins\PluginInUseException;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Pagina dei plugin: attiva e disattiva quelli installati. Riservata al root
 * (vedi middleware 'root' su queste rotte).
 */
class PluginsController extends Controller
{
    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly PluginManager $manager,
    ) {}

    public function index(): View
    {
        return view('admin.plugins.index', ['plugins' => $this->plugins]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $plugin = $this->requestedPlugin($request);
        $missing = $this->plugins->disabled()->only($this->plugins->withRequirements([$plugin->package]))->except($plugin->package);

        try {
            $this->manager->enable($plugin->package);
        } catch (Throwable $e) {
            report($e);

            return to_route('admin.plugins.index')->withErrors([
                'plugin' => "Non è stato possibile attivare {$plugin->name}, che resta spento: {$e->getMessage()}",
            ]);
        }

        return to_route('admin.plugins.index')->with('status', $missing->isEmpty()
            ? "{$plugin->name}: attivato."
            : "{$plugin->name}: attivato insieme a {$missing->pluck('name')->join(', ', ' e ')}.");
    }

    public function disable(Request $request): RedirectResponse
    {
        $plugin = $this->requestedPlugin($request);

        try {
            $this->manager->disable($plugin->package);
        } catch (PluginInUseException $e) {
            return to_route('admin.plugins.index')->withErrors(['plugin' => $e->getMessage()]);
        }

        return to_route('admin.plugins.index')->with('status', "{$plugin->name}: disattivato. I suoi dati sono conservati.");
    }

    private function requestedPlugin(Request $request): Plugin
    {
        return $this->plugins->selectable()->get($request->string('plugin')->toString()) ?? abort(404);
    }
}
