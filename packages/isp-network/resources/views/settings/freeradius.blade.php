@extends('layouts.app')

@section('title', 'Integrazioni · FreeRADIUS')

@section('content')
@php
    $tourSteps = [
        ['selector' => '[data-tour="freeradius-form"]', 'title' => 'Configurare un server', 'text' => 'Host, porta, database e credenziali del server FreeRADIUS. "Test connessione" verifica i valori senza salvare, la password resta sempre cifrata.'],
        ['selector' => '[data-tour="freeradius-list"]', 'title' => 'Server salvati', 'text' => 'Tutti i FreeRADIUS configurati, con lo stato (attivo/disabilitato). "Modifica" ricarica il form sopra con i suoi dati.'],
    ];
@endphp
<x-tour-steps :steps="$tourSteps" />
<div class="space-y-6">

    <div>
        <h1 class="text-xl font-light text-ink-800">
            FreeRADIUS
        </h1>

        <p class="mt-1 text-sm text-ink-500">
            Integrazione in sola lettura. Configura e verifica i server RADIUS senza modificare il Network Status.
        </p>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('test_success'))
        <div class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">
            {{ session('test_success') }}
        </div>
    @endif

    @if (session('test_error'))
        <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
            {{ session('test_error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
            <ul class="list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif


    {{-- FORM CONFIGURAZIONE --}}
    <form data-tour="freeradius-form" method="POST" action="{{ route('settings.freeradius.save') }}">
        @csrf

        <input
            type="hidden"
            name="server_id"
            value="{{ old('server_id', $editServer?->id) }}"
        >

        <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm">

            <div class="mb-6 flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-ink-900">
                        {{ $editServer ? 'Modifica FreeRADIUS' : 'Nuovo FreeRADIUS' }}
                    </h2>

                    @if (! $editServer)
                        <p class="mt-1 text-sm text-ink-500">
                            Verrà salvato con il nome
                            <strong>{{ $nextName }}</strong>.
                        </p>
                    @endif
                </div>

                @if ($editServer)
                    <a
                        href="{{ route('settings.freeradius') }}"
                        class="text-sm font-medium text-ink-500 hover:text-ink-900"
                    >
                        Annulla modifica
                    </a>
                @endif
            </div>

            @if ($editServer)
                <div class="mb-5">
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Nome Radius
                    </label>

                    <input
                        type="text"
                        name="name"
                        value="{{ old('name', $editServer->name) }}"
                        class="w-full rounded-xl border-ink-200"
                        required
                    >
                </div>
            @endif

            <label class="mb-6 flex items-center gap-3 rounded-xl border border-ink-100 p-4">
                <input
                    type="checkbox"
                    name="enabled"
                    value="1"
                    @checked(old('enabled', $editServer?->enabled ?? false))
                    class="rounded border-ink-200"
                >

                <div>
                    <div class="font-medium text-ink-900">
                        Abilita integrazione
                    </div>

                    <div class="text-sm text-ink-500">
                        Consente l'utilizzo di questo server per le letture FreeRADIUS.
                    </div>
                </div>
            </label>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Host database
                    </label>

                    <input
                        type="text"
                        name="host"
                        value="{{ old('host', $editServer?->host) }}"
                        placeholder="rad01.zeniith.it"
                        class="w-full rounded-xl border-ink-200"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Porta
                    </label>

                    <input
                        type="number"
                        name="port"
                        value="{{ old('port', $editServer?->port ?? 3306) }}"
                        class="w-full rounded-xl border-ink-200"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Database
                    </label>

                    <input
                        type="text"
                        name="database"
                        value="{{ old('database', $editServer?->database) }}"
                        placeholder="radius"
                        class="w-full rounded-xl border-ink-200"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Username
                    </label>

                    <input
                        type="text"
                        name="username"
                        value="{{ old('username', $editServer?->username) }}"
                        class="w-full rounded-xl border-ink-200"
                    >
                </div>

                <div class="md:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink-700">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        value=""
                        placeholder="{{ $editServer && $editServer->password ? 'Password già configurata, lascia vuoto per mantenerla' : 'Password database' }}"
                        autocomplete="new-password"
                        class="w-full rounded-xl border-ink-200"
                    >

                    <p class="mt-2 text-xs text-ink-500">
                        La password viene cifrata nel database e non viene mai mostrata in chiaro.
                    </p>
                </div>

            </div>

            {{-- TEST + SALVA --}}
            <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">

                <div class="rounded-xl border border-ink-100 bg-ink-50 p-5">
                    <h3 class="font-semibold text-ink-900">
                        Test connessione
                    </h3>

                    <p class="mt-1 text-sm text-ink-500">
                        Prova i valori inseriti sopra senza dover prima salvare.
                    </p>

                    <button
                        type="submit"
                        formaction="{{ route('settings.freeradius.test') }}"
                        formmethod="POST"
                        class="mt-4 w-full rounded-xl bg-success-600 px-4 py-2.5 font-medium text-white hover:bg-success-700"
                    >
                        Test connessione
                    </button>
                </div>

                <div class="rounded-xl border border-ink-100 bg-ink-50 p-5">
                    <h3 class="font-semibold text-ink-900">
                        {{ $editServer ? 'Salva modifiche' : 'Salva configurazione' }}
                    </h3>

                    <p class="mt-1 text-sm text-ink-500">
                        La configurazione apparirà nell'elenco sottostante.
                    </p>

                    <button
                        type="submit"
                        class="mt-4 w-full rounded-xl bg-brand-600 px-4 py-2.5 font-medium text-white hover:bg-brand-700"
                    >
                        {{ $editServer ? 'Salva modifiche' : 'Salva' }}
                    </button>
                </div>

            </div>

        </div>
    </form>


    {{-- RADIUS SALVATI --}}
    <div data-tour="freeradius-list">
        <h2 class="mb-4 text-lg font-semibold text-ink-900">
            FreeRADIUS salvati
        </h2>

        @if ($servers->isEmpty())

            <div class="rounded-2xl border border-dashed border-ink-200 bg-white p-8 text-center text-ink-500">
                Nessun FreeRADIUS salvato.
            </div>

        @else

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">

                @foreach ($servers as $server)

                    <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">

                        <div class="flex items-start justify-between gap-3">

                            <div>
                                <h3 class="font-semibold text-ink-900">
                                    {{ $server->name }}
                                </h3>

                                <p class="mt-1 text-sm text-ink-500">
                                    {{ $server->host ?: 'Host non configurato' }}
                                    @if ($server->port)
                                        :{{ $server->port }}
                                    @endif
                                </p>
                            </div>

                            <span class="zn-badge
                                {{ $server->enabled
                                    ? 'bg-success-100 text-success-700'
                                    : 'bg-ink-100 text-ink-500' }}">
                                {{ $server->enabled ? 'Attivo' : 'Disabilitato' }}
                            </span>

                        </div>

                        <div class="mt-4 space-y-1 text-sm text-ink-500">
                            <div>
                                Database:
                                <strong>{{ $server->database ?: '-' }}</strong>
                            </div>

                            <div>
                                Username:
                                <strong>{{ $server->username ?: '-' }}</strong>
                            </div>
                        </div>

                        <div class="mt-5 flex gap-2">

                            <a
                                href="{{ route('settings.freeradius', ['edit' => $server->id]) }}"
                                class="flex-1 rounded-lg bg-ink-100 px-3 py-2 text-center text-sm font-medium text-ink-700 hover:bg-ink-100"
                            >
                                Modifica
                            </a>

                            <form
                                method="POST"
                                action="{{ route('settings.freeradius.destroy', $server) }}"
                                class="flex-1"
                                onsubmit="return confirm('Eliminare {{ $server->name }}?')"
                            >
                                @csrf
                                @method('DELETE')

                                <button
                                    type="submit"
                                    class="w-full rounded-lg bg-critical-50 px-3 py-2 text-sm font-medium text-critical-600 hover:bg-critical-100"
                                >
                                    Elimina
                                </button>
                            </form>

                        </div>

                    </div>

                @endforeach

            </div>

        @endif
    </div>

</div>
@endsection
