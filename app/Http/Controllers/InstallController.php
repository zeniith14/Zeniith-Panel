<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\EnvFileWriter;
use App\Support\InstallationStatus;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginRepository;
use App\Support\Plugins\PluginState;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Pdo\Mysql;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Wizard di installazione in tre passi, interamente da browser: niente
 * .env da modificare a mano. Passo 1 sceglie e verifica il database
 * (sqlite, MySQL locale o MySQL/MariaDB cloud - stessa scelta descritta
 * in .env.example, qui però testata dal vivo prima di salvarla) e lancia
 * le migrazioni del core; passo 2 sceglie i plugin e crea le loro tabelle;
 * passo 3 crea l'utente root. Dopo il passo 3 il middleware
 * EnsureAppIsInstalled chiude per sempre l'accesso a queste rotte.
 */
class InstallController extends Controller
{
    public function __construct(
        private readonly PluginRepository $plugins,
        private readonly PluginState $pluginState,
    ) {}

    public function showDatabase(): View|RedirectResponse
    {
        if (InstallationStatus::isInstalled()) {
            return redirect()->route('login');
        }

        return view('install.database', ['connectors' => $this->plugins->connectors()]);
    }

    public function storeDatabase(Request $request): RedirectResponse
    {
        if (InstallationStatus::isInstalled()) {
            return redirect()->route('login');
        }

        // Finiscono nel file .env: niente a capo o altri caratteri di controllo.
        $plain = 'not_regex:/[\x00-\x1F\x7F]/';

        $data = $request->validate([
            'db_type' => ['required', 'in:sqlite,mysql,pgsql'],
            'db_host' => ['required_unless:db_type,sqlite', 'nullable', 'string', 'max:255', $plain],
            'db_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'db_database' => ['required_unless:db_type,sqlite', 'nullable', 'string', 'max:255', $plain],
            'db_username' => ['required_unless:db_type,sqlite', 'nullable', 'string', 'max:255', $plain],
            'db_password' => ['nullable', 'string', 'max:255', $plain],
            'db_ssl_ca' => ['nullable', 'string', 'max:500', $plain],
            'db_sslmode' => ['nullable', 'in:disable,allow,prefer,require,verify-ca,verify-full'],
            'db_location' => ['nullable', 'in:device,local,cloud'],
            'connectors' => ['nullable', 'array'],
            'connectors.*' => ['string', Rule::in($this->plugins->connectors()->keys())],
        ]);
        $connectors = $data['connectors'] ?? [];

        foreach ($this->plugins->connectors()->only($connectors) as $connector) {
            if (($data['db_location'] ?? null) === 'cloud' || ! in_array($data['db_type'], $connector->databases, true)) {
                throw ValidationException::withMessages([
                    'connectors' => "{$connector->name} funziona solo con un database locale SQLite o MySQL.",
                ]);
            }
        }

        $connection = $data['db_type'];
        $env = ['DB_CONNECTION' => $connection];

        if ($connection === 'sqlite') {
            $sqlitePath = database_path('database.sqlite');

            if (! is_file($sqlitePath)) {
                touch($sqlitePath);
            }

            $env['DB_DATABASE'] = $sqlitePath;

            config(['database.connections.sqlite.database' => $sqlitePath]);
        } elseif ($connection === 'mysql') {
            $env['DB_HOST'] = $data['db_host'];
            $env['DB_PORT'] = $data['db_port'] ?: 3306;
            $env['DB_DATABASE'] = $data['db_database'];
            $env['DB_USERNAME'] = $data['db_username'];
            $env['DB_PASSWORD'] = $data['db_password'] ?? '';

            config([
                'database.connections.mysql.host' => $env['DB_HOST'],
                'database.connections.mysql.port' => $env['DB_PORT'],
                'database.connections.mysql.database' => $env['DB_DATABASE'],
                'database.connections.mysql.username' => $env['DB_USERNAME'],
                'database.connections.mysql.password' => $env['DB_PASSWORD'],
            ]);

            // TLS verso provider cloud che lo richiedono (PlanetScale, AWS
            // RDS, ...) - stessa opzione già cablata in config/database.php
            // per l'uso "manuale" via .env, qui solo applicata subito per
            // poter testare la connessione prima di salvare niente.
            if (filled($data['db_ssl_ca'] ?? null)) {
                $env['MYSQL_ATTR_SSL_CA'] = $data['db_ssl_ca'];
                config(['database.connections.mysql.options' => [
                    Mysql::ATTR_SSL_CA => $data['db_ssl_ca'],
                ]]);
            }
        } else {
            // pgsql - stesso schema di Supabase/Neon/qualunque Postgres
            // gestito: host pubblico + porta + utente + password + TLS via
            // sslmode (quasi sempre "require" su questi provider, i loro
            // certificati sono già riconosciuti senza bisogno di un CA file
            // a parte).
            $env['DB_HOST'] = $data['db_host'];
            $env['DB_PORT'] = $data['db_port'] ?: 5432;
            $env['DB_DATABASE'] = $data['db_database'];
            $env['DB_USERNAME'] = $data['db_username'];
            $env['DB_PASSWORD'] = $data['db_password'] ?? '';
            $env['DB_SSLMODE'] = $data['db_sslmode'] ?? 'require';

            config([
                'database.connections.pgsql.host' => $env['DB_HOST'],
                'database.connections.pgsql.port' => $env['DB_PORT'],
                'database.connections.pgsql.database' => $env['DB_DATABASE'],
                'database.connections.pgsql.username' => $env['DB_USERNAME'],
                'database.connections.pgsql.password' => $env['DB_PASSWORD'],
                'database.connections.pgsql.sslmode' => $env['DB_SSLMODE'],
            ]);
        }

        // La cache predefinita sta nel database ed è già legata alla vecchia
        // connessione: la migrazione dei permessi la svuota e fallirebbe a
        // metà, lasciando tabelle incomplete. In memoria per questa richiesta.
        config(['database.default' => $connection, 'cache.default' => 'array']);
        DB::purge($connection);
        app(PermissionRegistrar::class)->initializeCache();

        try {
            DB::connection($connection)->getPdo();
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'db_connection' => 'Connessione al database non riuscita: '.$e->getMessage(),
            ]);
        }

        // Solo da qui in poi scriviamo davvero - prima del test di
        // connessione non vogliamo salvare credenziali che magari sono
        // sbagliate.
        // Il blocco (su file: qui il database può essere ancora vuoto) evita
        // che un doppio invio lanci due volte le stesse migrazioni insieme.
        try {
            Cache::store('file')->lock('install-database', 180)->block(120, function () use ($env, $connectors): void {
                set_time_limit(180);
                EnvFileWriter::set($env);

                if (blank(env('APP_KEY'))) {
                    Artisan::call('key:generate', ['--force' => true]);
                }

                $this->migrateCore($connectors);
            });
        } catch (LockTimeoutException) {
            return back()->withInput()->withErrors([
                'db_connection' => 'Installazione già in corso: attendi un paio di minuti e riprova.',
            ]);
        }

        return redirect()->route('install.plugins');
    }

    /**
     * Solo le tabelle del core: quelle dei plugin arrivano dopo la scelta del
     * passo 2.
     *
     * @param  list<string>  $connectors
     */
    private function migrateCore(array $connectors): void
    {
        $this->pluginState->save([]);

        Artisan::call('migrate', ['--path' => database_path('migrations'), '--realpath' => true, '--force' => true]);
        Artisan::call('db:seed', ['--class' => 'PermissionSeeder', '--force' => true]);

        // I plugin restano da scegliere: showAdmin() e storeAdmin() rimandano al
        // passo 2, che attiva anche i collegamenti scelti qui.
        $this->pluginState->savePendingConnectors($connectors);
    }

    public function showPlugins(): View|RedirectResponse
    {
        if ($redirect = $this->redirectUnlessDatabaseStepIsDone()) {
            return $redirect;
        }

        $plugins = $this->plugins->selectable();

        return view('install.plugins', [
            'repository' => $this->plugins,
            'plugins' => $plugins,
            'selected' => old('plugins', $this->pluginState->enabled() ?? $plugins->where('isDefault', true)->keys()->all()),
        ]);
    }

    public function storePlugins(Request $request, PluginManager $manager): RedirectResponse
    {
        if ($redirect = $this->redirectUnlessDatabaseStepIsDone()) {
            return $redirect;
        }

        $data = $request->validate([
            'plugins' => ['nullable', 'array'],
            'plugins.*' => ['string', Rule::in($this->plugins->selectable()->keys())],
        ]);

        try {
            $manager->enableOnly([...$data['plugins'] ?? [], ...$this->chosenConnectors()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors([
                'plugins' => 'Preparazione dei plugin non riuscita: '.$e->getMessage(),
            ]);
        }

        return redirect()->route('install.admin');
    }

    /** @return list<string> Quelli del passo 1, anche se si torna al passo 2 dopo averlo già inviato. */
    private function chosenConnectors(): array
    {
        return $this->pluginState->pendingConnectors()
            ?? array_values(array_intersect($this->pluginState->enabled() ?? [], $this->plugins->connectors()->keys()->all()));
    }

    public function showAdmin(): View|RedirectResponse
    {
        if ($redirect = $this->redirectUnlessPluginStepIsDone()) {
            return $redirect;
        }

        return view('install.admin');
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        if ($redirect = $this->redirectUnlessPluginStepIsDone()) {
            return $redirect;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        // Un doppio clic manda due richieste insieme: la seconda aspetta qui e
        // poi trova l'installazione già completata.
        try {
            $user = Cache::store('file')->lock('install-admin', 60)->block(30, fn (): ?User => $this->createRootUser($data));
        } catch (LockTimeoutException) {
            return back()->withInput()->withErrors([
                'email' => 'Creazione dell\'account già in corso: attendi qualche secondo e riprova.',
            ]);
        }

        if ($user === null) {
            return redirect()->route('login');
        }

        auth()->login($user);

        return redirect()->route('dashboard')->with('status', 'Installazione completata. Benvenuto in Zeniith Panel.');
    }

    private function redirectUnlessDatabaseStepIsDone(): ?RedirectResponse
    {
        return match (true) {
            InstallationStatus::isInstalled() => redirect()->route('login'),
            ! InstallationStatus::isDatabaseReady() => redirect()->route('install.database'),
            default => null,
        };
    }

    private function redirectUnlessPluginStepIsDone(): ?RedirectResponse
    {
        return $this->redirectUnlessDatabaseStepIsDone()
            ?? ($this->pluginState->enabled() === null ? redirect()->route('install.plugins') : null);
    }

    /**
     * Utente e ruolo nella stessa transazione: un errore a metà non deve
     * lasciare un account senza ruolo root, che bloccherebbe il wizard.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    private function createRootUser(array $data): ?User
    {
        if (InstallationStatus::isInstalled()) {
            return null;
        }

        return DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            // 'role' non è mass-assignabile di proposito (vedi #[Fillable] su
            // App\Models\User e lo stesso pattern in MakeUserRoot): forceFill
            // qui è un'operazione deliberata, l'unica root che potrà mai
            // esistere creata da questo wizard.
            $user->forceFill([
                'role' => 'root',
                'email_verified_at' => now(),
            ])->save();

            return $user;
        });
    }
}
