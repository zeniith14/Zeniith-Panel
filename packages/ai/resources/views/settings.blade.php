@extends('layouts.app')

@section('title', 'Intelligenza artificiale')

@php
    $field = 'mt-1 block w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-normal text-ink-800';
    $label = 'block text-xs font-semibold text-ink-600';
    $help = 'mt-1 text-xs font-normal text-ink-500';
    $secondary = 'rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm font-semibold text-ink-700 hover:bg-ink-50';
@endphp

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Impostazioni</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Intelligenza artificiale</h1>
            <p class="mt-1 text-sm text-ink-500">Scegli il modello che prepara riassunti e bozze. Nulla viene inviato ai clienti senza che qualcuno lo rilegga.</p>
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

        <form method="POST" action="{{ route('settings.ai.update') }}" x-data="{ provider: @js(old('provider', $setting->provider ?? '')) }" class="space-y-4 rounded-2xl border border-ink-200 bg-white p-5">
            @csrf
            @method('PUT')
            <label class="{{ $label }}">Collegamento
                <select name="provider" x-model="provider" class="{{ $field }}">
                    <option value="">Spento</option>
                    @foreach ($providers as $provider)<option value="{{ $provider->value }}">{{ $provider->label() }}</option>@endforeach
                </select>
            </label>
            <div x-show="provider" x-cloak class="space-y-4">
                <label class="{{ $label }}" x-show="provider === 'ollama' || provider === 'openai-compatible'">Indirizzo
                    <input type="url" name="url" value="{{ old('url', $setting->url) }}" :placeholder="provider === 'ollama' ? 'http://ollama:11434' : 'https://esempio.test/v1'" class="{{ $field }}">
                    <span class="{{ $help }}">Con Ollama nel Docker del pannello l’indirizzo è http://ollama:11434.</span>
                </label>
                <label class="{{ $label }}">Chiave
                    <input type="password" name="api_key" autocomplete="new-password" placeholder="{{ filled($setting->api_key) ? 'Salvata: lascia vuoto per non cambiarla' : '' }}" class="{{ $field }}">
                    <span class="{{ $help }}">La tua chiave del servizio, salvata cifrata. Le spese sono sul tuo conto. Con Ollama di solito non serve.</span>
                </label>
                @if (filled($setting->api_key))
                    <label class="flex items-center gap-1.5 text-sm text-ink-700"><input type="checkbox" name="remove_key" value="1"> Cancella la chiave salvata</label>
                @endif
                <label class="{{ $label }}">Modello
                    <input name="model" list="ai-models" maxlength="150" value="{{ old('model', $setting->model) }}" autocomplete="off" class="{{ $field }}">
                    <datalist id="ai-models">@foreach ($models as $model)<option value="{{ $model }}"></option>@endforeach</datalist>
                    <span class="{{ $help }}">Salva il collegamento, poi usa “Elenca i modelli” per vedere quelli disponibili.</span>
                </label>
                <label class="{{ $label }}">Tempo massimo di attesa (secondi)
                    <input type="number" name="timeout" min="10" max="600" required value="{{ old('timeout', $setting->timeout) }}" class="{{ $field }} !w-32">
                    <span class="{{ $help }}">Un modello locale senza scheda video può impiegare minuti.</span>
                </label>
                <label class="{{ $label }}">Indicazioni per le risposte (facoltative)
                    <textarea name="instructions" rows="3" maxlength="2000" class="{{ $field }}">{{ old('instructions', $setting->instructions) }}</textarea>
                    <span class="{{ $help }}">Per esempio il tono, la firma o cosa non promettere mai.</span>
                </label>
                <div class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-ink-800">
                    <label class="flex items-start gap-2">
                        <input type="checkbox" name="external_consent" value="1" class="mt-1">
                        <span>Se il modello non è nella mia rete, accetto che i testi dei ticket vengano inviati al servizio scelto. Indirizzi email, telefoni, IBAN e codici fiscali riconosciuti vengono oscurati; nomi e altri dati scritti nel testo no.</span>
                    </label>
                    @if ($setting->consented_at && $external)<p class="{{ $help }}">Accettato il {{ $setting->consented_at->toDisplayTimezone()->format('d/m/Y') }} per il collegamento attuale.</p>@endif
                </div>
            </div>
            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva</button>
        </form>

        @if ($setting->provider)
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('settings.ai.models') }}">@csrf<button class="{{ $secondary }}">Elenca i modelli</button></form>
                <form method="POST" action="{{ route('settings.ai.test') }}">@csrf<button class="{{ $secondary }}">Prova il collegamento</button></form>
                <span class="text-sm text-ink-600">{{ $usable ? ($external ? 'Attivo: i testi escono dal tuo server.' : 'Attivo: i testi restano nella tua rete.') : 'Non ancora utilizzabile.' }}</span>
            </div>
        @endif

        <details class="rounded-2xl border border-ink-200 bg-white p-5 text-sm text-ink-700">
            <summary class="cursor-pointer font-semibold text-ink-800">Come avviare un modello locale gratuito</summary>
            <p class="mt-2">Sul server del pannello, nella sua cartella, esegui:</p>
            <pre class="mt-2 overflow-x-auto rounded-lg bg-ink-100 p-3 text-xs">docker compose --profile ai up -d ollama
docker compose exec ollama ollama pull qwen3:4b</pre>
            <p class="mt-2">Poi scegli “Modello locale”, indirizzo <code>http://ollama:11434</code> e il modello scaricato. Un modello di circa 4 miliardi di parametri chiede almeno 4 GB di RAM libera. L’elenco dei modelli è su ollama.com/library.</p>
        </details>

        @if ($requests->isNotEmpty())
            <section class="rounded-2xl border border-ink-200 bg-white p-5">
                <h2 class="text-sm font-semibold text-ink-800">Ultime richieste</h2>
                <p class="{{ $help }}">Il registro non conserva i testi.</p>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="text-xs text-ink-500"><tr><th class="py-1 pr-3">Quando</th><th class="pr-3">Chi</th><th class="pr-3">Modello</th><th class="pr-3">Dove</th><th>Esito</th></tr></thead>
                        <tbody class="divide-y divide-ink-100">
                            @foreach ($requests as $request)
                                <tr>
                                    <td class="py-1.5 pr-3 tabular-nums">{{ $request->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</td>
                                    <td class="pr-3">{{ $request->user?->name ?? 'Utente rimosso' }}</td>
                                    <td class="pr-3">{{ $request->model }}</td>
                                    <td class="pr-3">{{ $request->external ? 'Esterno' : 'Locale' }}</td>
                                    <td>{{ $request->succeeded ? 'Riuscita' : 'Non riuscita' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
