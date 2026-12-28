<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAppIsInstalled;
use App\Models\User;
use App\Support\Plugins\PluginState;
use Illuminate\Foundation\Providers\FoundationServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Nota: qui NON testiamo storeDatabase() (passo 1, scelta/test del
 * database), perché scrive davvero nel file .env del progetto
 * (EnvFileWriter) - farlo girare dentro la suite di test sovrascriverebbe
 * l'.env reale di chi lancia "php artisan test". I test seguenti coprono
 * invece il cancello (EnsureAppIsInstalled) e il passo 3 (creazione root),
 * che non toccano il filesystem.
 */
class InstallControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withMiddleware(EnsureAppIsInstalled::class);
        $this->app->make(PluginState::class)->save([]);
    }

    protected function tearDown(): void
    {
        $this->app->make(PluginState::class)->forget();

        parent::tearDown();
    }

    public function test_any_page_redirects_to_the_installer_when_no_root_user_exists(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('install.database'));
    }

    public function test_the_installer_is_closed_once_a_root_user_exists(): void
    {
        User::factory()->create(['role' => 'root']);

        $this->get(route('install.database'))->assertRedirect(route('login'));
        $this->get(route('install.admin'))->assertRedirect(route('login'));
        $this->get(route('install.plugins'))->assertRedirect(route('login'));
        $this->post(route('install.plugins.store'), ['plugins' => []])->assertRedirect(route('login'));
        $this->post(route('install.database.store'), ['db_type' => 'sqlite'])->assertRedirect(route('login'));
        $this->post(route('install.admin.store'))->assertRedirect(route('login'));
        $this->assertSame(1, User::query()->count());
    }

    public function test_the_admin_step_waits_for_the_plugin_choice(): void
    {
        $this->app->make(PluginState::class)->forget();

        $this->get(route('install.admin'))->assertRedirect(route('install.plugins'));
        $this->post(route('install.admin.store'), $this->adminData())->assertRedirect(route('install.plugins'));

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_plugin_step_enables_the_chosen_plugins_and_what_they_require(): void
    {
        $this->get(route('install.plugins'))->assertOk()->assertSee('Servizi e provisioning');

        $this->post(route('install.plugins.store'), ['plugins' => ['panel/isp-provisioning']])
            ->assertRedirect(route('install.admin'));

        $this->assertEqualsCanonicalizing(
            ['panel/isp-network', 'panel/isp-provisioning'],
            $this->app->make(PluginState::class)->enabled(),
        );
    }

    public function test_danea_is_offered_with_the_database_and_not_among_the_plugins(): void
    {
        $this->get(route('install.database'))->assertOk()->assertSee('Danea EasyFatt');
        $this->get(route('install.plugins'))->assertOk()->assertDontSee('Danea');
        $this->post(route('install.plugins.store'), ['plugins' => ['panel/danea-sync']])->assertSessionHasErrors('plugins.0');
    }

    public function test_danea_is_refused_without_a_local_sqlite_or_mysql_database(): void
    {
        $data = ['db_host' => 'db', 'db_database' => 'x', 'db_username' => 'x', 'connectors' => ['panel/danea-sync']];

        // Si ferma alla validazione: il file .env non viene toccato.
        $this->post(route('install.database.store'), [...$data, 'db_type' => 'pgsql', 'db_location' => 'local'])->assertSessionHasErrors('connectors');
        $this->post(route('install.database.store'), [...$data, 'db_type' => 'mysql', 'db_location' => 'cloud'])->assertSessionHasErrors('connectors');
    }

    public function test_the_choice_made_with_the_database_survives_the_plugin_step(): void
    {
        $state = $this->app->make(PluginState::class);
        $state->savePendingConnectors(['panel/danea-sync']);
        $this->assertNull($state->enabled());

        // Anche tornando indietro e inviando di nuovo il passo 2.
        foreach ([['panel/billing'], []] as $plugins) {
            $this->post(route('install.plugins.store'), ['plugins' => $plugins])->assertRedirect(route('install.admin'));
            $this->assertEqualsCanonicalizing([...$plugins, 'panel/danea-sync'], $state->enabled());
        }

        $state->savePendingConnectors([]);
        $this->post(route('install.plugins.store'), ['plugins' => []]);
        $this->assertSame([], $state->enabled());
    }

    public function test_the_plugin_step_accepts_no_plugins_and_rejects_unknown_ones(): void
    {
        $this->post(route('install.plugins.store'), ['plugins' => ['panel/inesistente']])
            ->assertSessionHasErrors('plugins.0');

        $this->post(route('install.plugins.store'))->assertRedirect(route('install.admin'));

        $this->assertSame([], $this->app->make(PluginState::class)->enabled());
    }

    public function test_the_admin_step_creates_a_root_user_and_logs_them_in(): void
    {
        $this->post(route('install.admin.store'), [
            'name' => 'Giuseppe',
            'email' => 'admin@zeniith.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('users', ['email' => 'admin@zeniith.test', 'role' => 'root']);
        $this->assertAuthenticatedAs(User::where('email', 'admin@zeniith.test')->first());
    }

    public function test_a_second_submit_after_the_first_goes_to_login_without_creating_another_user(): void
    {
        $this->post(route('install.admin.store'), $this->adminData())->assertRedirect(route('dashboard'));
        auth()->logout();

        $this->post(route('install.admin.store'), $this->adminData())->assertRedirect(route('login'));

        $this->assertSame(1, User::query()->count());
    }

    public function test_a_submit_waiting_for_a_concurrent_one_goes_to_login_once_that_one_has_finished(): void
    {
        $firstRequest = Cache::store('file')->lock('install-admin', 60);
        $this->assertTrue($firstRequest->get());

        // Il secondo invio ha già superato i controlli iniziali ed è in
        // attesa del blocco: solo ora il primo finisce e crea il root.
        Sleep::fake();
        Sleep::whenFakingSleep(function () use ($firstRequest): void {
            if (User::query()->doesntExist()) {
                User::factory()->create(['role' => 'root', 'email' => 'admin@zeniith.test']);
                $firstRequest->release();
            }
        });

        $this->post(route('install.admin.store'), $this->adminData())->assertRedirect(route('login'));

        $this->assertSame(1, User::query()->count());
    }

    public function test_a_failure_while_assigning_the_role_leaves_no_half_created_user(): void
    {
        User::updating(fn () => throw new RuntimeException('Errore simulato'));

        $this->post(route('install.admin.store'), $this->adminData())->assertServerError();

        $this->assertSame(0, User::query()->count());
    }

    public function test_the_debug_error_page_hides_passwords(): void
    {
        // Laravel registra la pagina di debug solo all'avvio e solo con
        // APP_DEBUG=true: va registrata di nuovo dopo averlo attivato, così il
        // test non dipende dal .env di chi lo esegue.
        config(['app.debug' => true]);
        $this->app->register(FoundationServiceProvider::class, force: true);

        User::creating(fn () => throw new RuntimeException('Errore simulato'));

        // Casuale: la pagina mostra anche il sorgente di questo test, dove una
        // password scritta per esteso comparirebbe comunque.
        $password = Str::random(20);

        $this->post(route('install.admin.store'), [
            ...$this->adminData(),
            'password' => $password,
            'password_confirmation' => $password,
        ])
            ->assertServerError()
            ->assertSee('Errore simulato')
            ->assertSee('********')
            ->assertDontSee($password);
    }

    /** @return array<string, string> */
    private function adminData(): array
    {
        return [
            'name' => 'Giuseppe',
            'email' => 'admin@zeniith.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ];
    }
}
