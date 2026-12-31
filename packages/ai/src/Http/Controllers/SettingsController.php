<?php

namespace Modules\Ai\Http\Controllers;

use App\Exceptions\AiUnavailable;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Ai\Http\Requests\SettingsRequest;
use Modules\Ai\Models\AiRequest;
use Modules\Ai\Models\AiSetting;
use Modules\Ai\Support\Assistant;
use Modules\Ai\Support\ModelCatalog;
use Modules\Ai\Support\Provider;
use Throwable;

class SettingsController extends Controller
{
    public function index(): View
    {
        $setting = AiSetting::current();

        return view('ai::settings', [
            'setting' => $setting,
            'providers' => Provider::cases(),
            'usable' => $setting->isUsable(),
            'external' => $setting->destination()?->isExternal(),
            'models' => session('ai_models', []),
            'requests' => AiRequest::query()->with('user:id,name')->latest('id')->limit(20)->get(),
        ]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $destination = $request->destination();
        $setting = AiSetting::current();
        $consent = [];

        if ($destination === null || ! $destination->isExternal()) {
            $consent = ['consented_destination' => null, 'consented_by_id' => null, 'consented_at' => null];
        } elseif ($setting->consented_destination !== $destination->identifier()) {
            $consent = ['consented_destination' => $destination->identifier(), 'consented_by_id' => $request->user()->id, 'consented_at' => now()];
        }

        $setting->fill([
            'provider' => $request->chosen()?->value,
            'url' => $request->chosen()?->fixedUrl() === null ? ($data['url'] ?? null) : null,
            'model' => $data['model'] ?? null,
            // Va calcolata prima di cambiare il collegamento salvato.
            'api_key' => $request->keyToSave(),
            'timeout' => $data['timeout'],
            'instructions' => $data['instructions'] ?? null,
            ...$consent,
        ])->save();

        return to_route('settings.ai.index')->with('status', match (true) {
            $setting->provider === null => 'Intelligenza artificiale spenta.',
            blank($setting->model) => 'Collegamento salvato. Ora elenca i modelli e scegline uno.',
            default => 'Impostazioni salvate. Fai la prova del collegamento.',
        });
    }

    public function models(ModelCatalog $catalog, Assistant $assistant): RedirectResponse
    {
        $setting = AiSetting::current();

        if ($setting->provider === null) {
            return to_route('settings.ai.index')->withErrors(['provider' => 'Scegli e salva prima il collegamento.']);
        }

        try {
            $models = $catalog->names($setting);
        } catch (Throwable $exception) {
            return to_route('settings.ai.index')->withErrors(['url' => $assistant->explain($exception)->getMessage()]);
        }

        return to_route('settings.ai.index')->with('ai_models', array_slice($models, 0, 300))->with('status', $models === []
            ? 'Il collegamento risponde ma non ha modelli: con Ollama scaricane uno.'
            : 'Modelli trovati: '.count($models).'. Scegline uno nel campo Modello e salva.');
    }

    public function test(Assistant $assistant): RedirectResponse
    {
        $setting = AiSetting::current();

        if (! $setting->isUsable()) {
            return to_route('settings.ai.index')->withErrors(['provider' => 'Completa e salva il collegamento prima della prova.']);
        }

        try {
            $assistant->ask($setting, 'Rispondi con una sola parola.', 'Scrivi: pronto');
        } catch (AiUnavailable $exception) {
            return to_route('settings.ai.index')->withErrors(['provider' => $exception->getMessage()]);
        }

        return to_route('settings.ai.index')->with('status', 'Il modello risponde.');
    }
}
