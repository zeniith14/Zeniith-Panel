<x-guest-layout>
    <h1 class="mb-1 text-center text-lg font-semibold text-ink-900">Configura il database</h1>
    <p class="mb-6 text-center text-sm text-ink-500">Passo 1 di 3 — dove vuoi che vivano i dati di Zeniith Panel?</p>

    @if ($errors->has('db_connection'))
        <div class="mb-5 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
            {{ $errors->first('db_connection') }}
        </div>
    @endif

    <form
        method="POST"
        action="{{ route('install.database.store') }}"
        @pageshow.window="if ($event.persisted) submitting = false"
        @submit="if (submitting) { $event.preventDefault(); return; } submitting = true; stepIndex = 0; setInterval(() => { stepIndex = (stepIndex + 1) % steps.length }, 1400)"
        x-data="{
            location: @js(old('db_location', 'device')),
            engine: '{{ old('db_type') === 'pgsql' ? 'pgsql' : (old('db_type') === 'mysql' ? 'mysql' : 'sqlite') }}',
            hostInput: '{{ old('db_host') }}',
            portInput: '{{ old('db_port') }}',
            databaseInput: '{{ old('db_database', 'zeniith') }}',
            usernameInput: '{{ old('db_username') }}',
            passwordInput: '',
            sslCaInput: '{{ old('db_ssl_ca') }}',
            sslModeInput: '{{ old('db_sslmode', 'require') }}',

            connectors: @js(old('connectors', [])),
            allows(databases) { return this.location !== 'cloud' && databases.includes(this.engine) },

            submitting: false,
            stepIndex: 0,
            steps: [
                'Connessione al database…',
                'Verifica delle credenziali…',
                'Preparazione delle tabelle…',
                'Quasi pronto…',
            ],

            get dbType() { return this.engine },
            get isZeroConfig() { return this.location === 'device' && this.engine !== 'sqlite' },
            get finalHost() { return this.isZeroConfig ? (this.engine === 'pgsql' ? 'db-pgsql' : 'db') : this.hostInput },
            get finalPort() { return this.isZeroConfig ? (this.engine === 'pgsql' ? '5432' : '3306') : this.portInput },
            get finalDatabase() { return this.isZeroConfig ? 'zeniith' : this.databaseInput },
            get finalUsername() { return this.isZeroConfig ? 'zeniith' : this.usernameInput },
            get finalPassword() { return this.isZeroConfig ? 'zeniith-local-dev' : this.passwordInput },
        }"
    >
        @csrf
        <input type="hidden" name="db_location" x-bind:value="location">
        <input type="hidden" name="db_type" x-bind:value="dbType">
        <input type="hidden" name="db_host" x-bind:value="finalHost">
        <input type="hidden" name="db_port" x-bind:value="finalPort">
        <input type="hidden" name="db_database" x-bind:value="finalDatabase">
        <input type="hidden" name="db_username" x-bind:value="finalUsername">
        <input type="hidden" name="db_password" x-bind:value="finalPassword">
        <input type="hidden" name="db_ssl_ca" x-bind:value="sslCaInput">
        <input type="hidden" name="db_sslmode" x-bind:value="isZeroConfig ? 'prefer' : sslModeInput">

        {{-- "Dove" prima di "con cosa": tre card per il posto, poi (tranne per
             SQLite) il motore, e per "Su questo dispositivo" i campi restano
             nascosti perché i valori sono già fissi (il container Docker di
             questo repo). --}}
        <div class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <button type="button" @click="location = 'device'; if (engine !== 'mysql' && engine !== 'pgsql') engine = 'sqlite'"
                class="flex flex-col items-center gap-2 rounded-xl border p-4 text-center transition"
                :class="location === 'device' ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-200' : 'border-ink-200 hover:border-ink-300'">
                <x-icon name="monitor" class="h-7 w-7" />
                <span class="text-sm font-medium text-ink-800">Su questo dispositivo</span>
                <span class="text-xs text-ink-500">SQLite, MySQL o PostgreSQL già pronti, zero configurazione</span>
            </button>

            <button type="button" @click="location = 'local'; if (engine === 'sqlite') engine = 'mysql'"
                class="flex flex-col items-center gap-2 rounded-xl border p-4 text-center transition"
                :class="location === 'local' ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-200' : 'border-ink-200 hover:border-ink-300'">
                <x-icon name="server" class="h-7 w-7" />
                <span class="text-sm font-medium text-ink-800">Rete locale</span>
                <span class="text-xs text-ink-500">Un'altra macchina della tua rete</span>
            </button>

            <button type="button" @click="location = 'cloud'; if (engine === 'sqlite') engine = 'mysql'"
                class="flex flex-col items-center gap-2 rounded-xl border p-4 text-center transition"
                :class="location === 'cloud' ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-200' : 'border-ink-200 hover:border-ink-300'">
                <x-icon name="cloud" class="h-7 w-7" />
                <span class="text-sm font-medium text-ink-800">Nel cloud</span>
                <span class="text-xs text-ink-500">Un provider gestito, anche gratuito</span>
            </button>
        </div>

        {{-- Motore: per "questo dispositivo" include anche SQLite, per
             "rete locale"/"cloud" solo i due che hanno senso da remoto. --}}
        <div class="mb-4">
            <x-input-label value="Motore del database" />
            <div class="mt-1 flex gap-2">
                <button type="button" x-show="location === 'device'" x-cloak @click="engine = 'sqlite'"
                    class="flex-1 rounded-lg border px-3 py-2 text-sm transition"
                    :class="engine === 'sqlite' ? 'border-brand-600 bg-white font-medium text-brand-700' : 'border-ink-200 text-ink-600 hover:border-ink-300'">
                    SQLite
                </button>
                <button type="button" @click="engine = 'mysql'"
                    class="flex-1 rounded-lg border px-3 py-2 text-sm transition"
                    :class="engine === 'mysql' ? 'border-brand-600 bg-white font-medium text-brand-700' : 'border-ink-200 text-ink-600 hover:border-ink-300'">
                    MySQL / MariaDB
                </button>
                <button type="button" @click="engine = 'pgsql'"
                    class="flex-1 rounded-lg border px-3 py-2 text-sm transition"
                    :class="engine === 'pgsql' ? 'border-brand-600 bg-white font-medium text-brand-700' : 'border-ink-200 text-ink-600 hover:border-ink-300'">
                    PostgreSQL
                </button>
            </div>
        </div>

        {{-- Zero-config: "questo dispositivo" + MySQL o PostgreSQL - nessun
             campo da riempire, solo un riepilogo di cosa verrà usato
             (il container Docker già incluso in questo repo). --}}
        <div x-show="isZeroConfig" x-cloak class="rounded-xl border border-ink-100 bg-ink-50/50 p-4 text-xs text-ink-600">
            <p>
                Useremo il database <strong x-text="engine === 'pgsql' ? 'PostgreSQL' : 'MySQL'"></strong> già incluso
                nel Docker di questo repo (nessuna password da ricordare, è un database di solo sviluppo/prova:
                host <code class="rounded bg-ink-100 px-1" x-text="finalHost"></code>,
                database <code class="rounded bg-ink-100 px-1" x-text="finalDatabase"></code>,
                utente <code class="rounded bg-ink-100 px-1" x-text="finalUsername"></code>).
            </p>
        </div>

        {{-- Rete locale / cloud: campi veri da compilare. --}}
        <div x-show="(location === 'local' || location === 'cloud') && engine !== 'sqlite'" x-cloak class="space-y-4 rounded-xl border border-ink-100 bg-ink-50/50 p-4">
            <p class="text-xs text-ink-500" x-show="location === 'local'">
                Per il Docker di questo repo, usa <code class="rounded bg-ink-100 px-1">db</code> come host (il nome
                del servizio nel docker-compose). Per un'altra macchina della tua rete, l'indirizzo IP o l'hostname
                locale.
            </p>
            <p class="text-xs text-ink-500" x-show="location === 'cloud'" x-cloak>
                Con <strong>Supabase</strong> (PostgreSQL, gratis fino a 2 progetti): Project Settings → Database →
                Connection parameters (quella "diretta", non il "Transaction pooler"). Con <strong>Neon</strong>
                (PostgreSQL, gratis fino a 100 progetti): la pagina "Connection Details". Con un MySQL cloud
                (PlanetScale, AWS RDS...): l'hostname pubblico fornito dal provider.
            </p>

            <div>
                <x-input-label for="db_host_input" value="Host" />
                <input id="db_host_input" type="text" x-model="hostInput" x-bind:placeholder="location === 'local' ? 'db oppure 192.168.1.X' : 'host.provider.com'"
                    class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                <x-input-error :messages="$errors->get('db_host')" class="mt-2" />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <x-input-label for="db_port_input" value="Porta" />
                    <input id="db_port_input" type="number" x-model="portInput" x-bind:placeholder="engine === 'pgsql' ? '5432' : '3306'"
                        class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                    <x-input-error :messages="$errors->get('db_port')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="db_database_input" value="Nome database" />
                    <input id="db_database_input" type="text" x-model="databaseInput"
                        class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                    <x-input-error :messages="$errors->get('db_database')" class="mt-2" />
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <x-input-label for="db_username_input" value="Utente" />
                    <input id="db_username_input" type="text" x-model="usernameInput"
                        class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                    <x-input-error :messages="$errors->get('db_username')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="db_password_input" value="Password" />
                    <input id="db_password_input" type="password" x-model="passwordInput"
                        class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                    <x-input-error :messages="$errors->get('db_password')" class="mt-2" />
                </div>
            </div>

            <div x-show="engine === 'mysql'" x-cloak>
                <x-input-label for="db_ssl_ca_input" value="Certificato CA (opzionale, solo se il provider richiede TLS)" />
                <input id="db_ssl_ca_input" type="text" x-model="sslCaInput" placeholder="/percorso/al/certificato-ca.pem"
                    class="mt-1 block w-full rounded border-ink-200 bg-white px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                <x-input-error :messages="$errors->get('db_ssl_ca')" class="mt-2" />
            </div>

            <div x-show="engine === 'pgsql'" x-cloak>
                <x-input-label value="Modalità TLS (lascia su &quot;require&quot; per Supabase/Neon)" />
                <select x-model="sslModeInput" class="mt-1 block w-full rounded border-ink-200 text-sm focus:border-brand-600 focus:ring-2 focus:ring-accent-300/60">
                    <option value="require">require (consigliato per provider cloud)</option>
                    <option value="prefer">prefer</option>
                    <option value="disable">disable (solo per un Postgres locale senza TLS)</option>
                </select>
                <x-input-error :messages="$errors->get('db_sslmode')" class="mt-2" />
            </div>
        </div>

        {{-- Collegamenti a programmi che lavorano solo su un database locale:
             si scelgono qui e non compaiono tra i plugin. --}}
        @if ($connectors->isNotEmpty())
            <fieldset class="mt-6">
                <legend class="block text-sm font-medium text-ink-700">Collegamenti <span class="font-normal text-ink-500">(facoltativi)</span></legend>
                @foreach ($connectors as $connector)
                    <label
                        class="mt-1 flex items-start gap-3 rounded-xl border p-4 transition-colors duration-150 focus-within:ring-2 focus-within:ring-accent-300 motion-reduce:transition-none"
                        :class="! allows(@js($connector->databases)) ? 'cursor-not-allowed border-ink-100 bg-ink-50/50' : (connectors.includes(@js($connector->package)) ? 'cursor-pointer border-brand-600 bg-brand-50/50' : 'cursor-pointer border-ink-200 hover:border-ink-300')"
                    >
                        <input
                            type="checkbox" name="connectors[]" value="{{ $connector->package }}"
                            x-model="connectors" :disabled="! allows(@js($connector->databases))"
                            aria-describedby="connector-{{ $loop->index }}-hint"
                            class="mt-0.5 h-4 w-4 shrink-0 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                        >
                        <span>
                            <span class="block text-sm font-medium text-ink-800">{{ $connector->name }}</span>
                            <span class="block text-xs text-ink-500">{{ $connector->description }}</span>
                            <span id="connector-{{ $loop->index }}-hint" class="mt-1 block text-xs text-ink-600">Disponibile solo con un database locale SQLite o MySQL.</span>
                        </span>
                    </label>
                @endforeach
                <x-input-error :messages="$errors->get('connectors')" class="mt-2" />
            </fieldset>
        @endif

        <div class="mt-6">
            <x-primary-button class="w-full" x-bind:disabled="submitting">
                <span x-show="!submitting">Verifica connessione e continua</span>
                <span x-show="submitting" x-cloak>Creazione in corso…</span>
            </x-primary-button>
        </div>

        {{-- Popup con animazione di caricamento: resta visibile finché il
             server non risponde (test di connessione + eventuali migrazioni),
             così non sembra che la pagina si sia bloccata. --}}
        <div
            x-show="submitting"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/60 backdrop-blur-sm"
        >
            <div class="mx-4 w-full max-w-sm rounded-2xl bg-white p-8 text-center shadow-xl">
                <div class="relative mx-auto mb-6 h-16 w-16">
                    <div class="zeniith-walk-bob text-brand-600">
                        <x-icon name="server" class="mx-auto h-12 w-12" />
                    </div>
                    <div class="absolute inset-x-0 bottom-0 flex justify-center gap-3">
                        <span class="zeniith-walk-leg-left h-3 w-1.5 rounded-full bg-brand-600"></span>
                        <span class="zeniith-walk-leg-right h-3 w-1.5 rounded-full bg-brand-600"></span>
                    </div>
                </div>
                <p class="text-sm font-medium text-ink-800" x-text="steps[stepIndex]"></p>
                <p class="mt-2 text-xs text-ink-400">Non chiudere questa pagina.</p>
            </div>
        </div>
    </form>

    <style>
        @keyframes zeniith-walk-bob {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-4px); }
        }
        @keyframes zeniith-walk-leg-left {
            0%, 100% { transform: translateY(0) scaleY(1); }
            50% { transform: translateY(2px) scaleY(0.7); }
        }
        @keyframes zeniith-walk-leg-right {
            0%, 100% { transform: translateY(2px) scaleY(0.7); }
            50% { transform: translateY(0) scaleY(1); }
        }
        .zeniith-walk-bob { animation: zeniith-walk-bob 0.6s ease-in-out infinite; }
        .zeniith-walk-leg-left { animation: zeniith-walk-leg-left 0.6s ease-in-out infinite; }
        .zeniith-walk-leg-right { animation: zeniith-walk-leg-right 0.6s ease-in-out infinite; }
    </style>
</x-guest-layout>
