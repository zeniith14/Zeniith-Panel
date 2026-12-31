<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAppIsInstalled;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\Plugins\HoldJobsOfDisabledPlugins;
use App\Support\Plugins\PluginRepository;
use App\Support\Plugins\PluginState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\Job;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Mockery;
use Modules\Billing\BillingServiceProvider;
use Modules\DaneaSync\DaneaSyncServiceProvider;
use Modules\IspProvisioning\Jobs\CreatePppoeUserJob;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PluginsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->state()->forget();

        parent::tearDown();
    }

    public function test_without_a_saved_choice_optional_plugins_stay_off(): void
    {
        $this->state()->forget();

        $this->assertEqualsCanonicalizing(['panel/ai', 'panel/appointments', 'panel/danea-sync', 'panel/hr', 'panel/isp-network', 'panel/isp-provisioning', 'panel/knowledge', 'panel/marketing', 'panel/sales', 'panel/signatures', 'panel/subscriptions', 'panel/communications', 'panel/planning', 'panel/projects', 'panel/purchasing', 'panel/warehouse', 'panel/voip-ucm', 'panel/attendance', 'panel/fleet', 'panel/maintenance', 'panel/repairs', 'panel/recruitment', 'panel/events', 'panel/surveys', 'panel/approvals', 'panel/quality', 'panel/manufacturing', 'panel/pos', 'panel/rental', 'panel/accounting', 'panel/website', 'panel/shop', 'panel/forum', 'panel/elearning', 'panel/livechat', 'panel/calendar', 'panel/todo', 'panel/lunch', 'panel/talent'], $this->plugins()->disabled()->keys()->all());
        $providers = $this->app->make(PackageManifest::class)->providers();
        $this->assertContains(BillingServiceProvider::class, $providers);
        $this->assertNotContains(DaneaSyncServiceProvider::class, $providers);
    }

    public function test_a_disabled_plugin_has_no_provider_routes_menu_or_permissions(): void
    {
        $this->restartWithoutPlugins();
        Artisan::call('migrate');

        $this->assertNotContains(BillingServiceProvider::class, $this->app->make(PackageManifest::class)->providers());
        $this->assertFalse(Route::has('billing.invoices.index'));
        $this->assertNotContains('billing.view', PermissionCatalog::allPermissionNames());
        $this->assertContains('clients.view', PermissionCatalog::allPermissionNames());

        $this->actingAs($this->root())->get(route('admin.plugins.index'))
            ->assertOk()
            ->assertDontSee('aria-label="Fatturazione"', false)
            ->assertDontSee('aria-label="Infrastruttura"', false)
            ->assertSee('Attiva Fatturazione');
    }

    public function test_the_core_pages_open_without_any_plugin(): void
    {
        $this->leaveTestTransaction();
        $this->restartWithoutPlugins();
        Artisan::call('migrate:fresh', ['--seed' => true]);
        $this->actingAs(User::query()->where('role', 'root')->sole());
        $site = CustomerSite::query()->firstOrFail();

        foreach ([
            route('dashboard'),
            route('map'),
            route('clients.index'),
            route('clients.show', $site->customer),
            route('clients.record.show', $site->customer),
            route('clients.edit', $site->customer),
            route('clients.create'),
            route('settings.sequences.index'),
            route('work-orders.index'),
            route('documents.index'),
            route('assets.index'),
            route('admin.users.index'),
            route('admin.roles.create'),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Danea');
        }

        // Anche un campo mandato a mano viene ignorato, senza validazioni.
        $this->post(route('clients.store'), ['name' => 'Senza Danea', 'status' => 'active', 'danea_code' => str_repeat('X', 80)])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customers', ['name' => 'Senza Danea']);
        $this->assertDatabaseCount('external_identifiers', 0);
    }

    public function test_a_plugin_adds_its_own_menu_entry_and_permissions(): void
    {
        $path = storage_path('framework/testing/plugin-di-prova');
        File::ensureDirectoryExists($path);
        File::put($path.'/composer.json', '{"name": "prova/plugin"}');
        File::put($path.'/plugin.json', json_encode([
            'name' => 'Plugin di prova',
            'description' => 'Prova',
            'default' => true,
            'permissions' => ['prova' => ['label' => 'Prova', 'actions' => ['view' => 'Vedere']]],
            'menu' => [['label' => 'Voce di prova', 'route' => 'dashboard', 'permission' => 'prova.view']],
        ]));
        // Nessuna scelta salvata: vale il default del plugin.
        $this->state()->forget();
        $this->app->instance(PluginRepository::class, new PluginRepository(['prova/plugin' => $path], $this->state()));

        try {
            $this->assertContains('prova.view', PermissionCatalog::allPermissionNames());
            $this->actingAs($this->root())->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('aria-label="Voce di prova"', false)
                // Senza "area" nel plugin.json la voce sta sotto "Altro".
                ->assertSeeInOrder(['aria-label="Altro"', 'aria-label="Voce di prova"'], false);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_enabling_a_plugin_also_enables_its_requirements(): void
    {
        $this->state()->save(['panel/billing']);

        $this->actingAs($this->root())
            ->post(route('admin.plugins.enable'), ['plugin' => 'panel/isp-provisioning'])
            ->assertRedirect(route('admin.plugins.index'))
            ->assertSessionHas('status', 'Servizi e provisioning: attivato insieme a Rete.');

        $this->assertEqualsCanonicalizing(
            ['panel/billing', 'panel/isp-network', 'panel/isp-provisioning'],
            $this->state()->enabled(),
        );
    }

    public function test_a_plugin_needed_by_an_active_one_cannot_be_disabled(): void
    {
        $this->actingAs($this->root())
            ->post(route('admin.plugins.disable'), ['plugin' => 'panel/isp-network'])
            ->assertSessionHasErrors('plugin');

        $this->assertTrue($this->plugins()->isEnabled('panel/isp-network'));
    }

    public function test_disabling_a_plugin_keeps_its_data_and_the_permissions_already_granted(): void
    {
        $role = Role::create(['name' => 'Commerciale', 'guard_name' => 'web']);
        $role->givePermissionTo('leads.view', 'clients.view');
        DB::table('leads')->insert(['company_name' => 'Prova', 'stage' => 'new']);

        $this->actingAs($this->root())
            ->post(route('admin.plugins.disable'), ['plugin' => 'panel/crm-pipeline'])
            ->assertRedirect(route('admin.plugins.index'));
        $this->put(route('admin.roles.update', $role), ['name' => 'Commerciale', 'permissions' => ['tickets.view']])
            ->assertSessionHasNoErrors();

        $this->assertFalse($this->plugins()->isEnabled('panel/crm-pipeline'));
        $this->assertDatabaseCount('leads', 1);
        $this->assertEqualsCanonicalizing(['leads.view', 'tickets.view'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_danea_is_not_in_the_plugin_page_but_a_command_can_switch_it(): void
    {
        $this->actingAs($this->root())->get(route('admin.plugins.index'))->assertOk()->assertDontSee('Attiva Danea')->assertDontSee('Disattiva Danea');
        $this->post(route('admin.plugins.disable'), ['plugin' => 'panel/danea-sync'])->assertNotFound();

        $this->artisan('panel:connector', ['package' => 'panel/danea-sync', '--off' => true])->assertSuccessful();
        $this->assertFalse($this->plugins()->isEnabled('panel/danea-sync'));
        // Su PostgreSQL il collegamento non è ammesso, quindi non si riaccende.
        $allowed = DB::connection()->getDriverName() !== 'pgsql';
        $this->artisan('panel:connector', ['package' => 'panel/danea-sync'])->assertExitCode($allowed ? 0 : 1);
        $this->assertSame($allowed, $this->plugins()->isEnabled('panel/danea-sync'));
        $this->artisan('panel:connector', ['package' => 'panel/billing'])->assertFailed();
    }

    public function test_only_root_can_manage_plugins(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('admin.plugins.index'))->assertForbidden();
        $this->post(route('admin.plugins.disable'), ['plugin' => 'panel/billing'])->assertForbidden();
        $this->assertTrue($this->plugins()->isEnabled('panel/billing'));
    }

    public function test_a_queued_job_of_a_disabled_plugin_is_held_instead_of_running(): void
    {
        $this->state()->save(['panel/isp-network']);
        $job = Mockery::mock(Job::class);
        $job->allows(['resolveQueuedJobClass' => CreatePppoeUserJob::class, 'getQueue' => 'default', 'getRawBody' => '{"uuid":"prova"}']);
        $job->expects('delete');

        $this->app->make(HoldJobsOfDisabledPlugins::class)->handle(new JobProcessing('database', $job));

        $this->assertStringContainsString('disattivato', DB::table('failed_jobs')->value('exception'));
    }

    public function test_without_the_isp_plugins_the_customer_pages_show_no_isp_items(): void
    {
        $this->leaveTestTransaction();
        $this->restartWithoutPlugins();
        Artisan::call('migrate:fresh');
        $this->withoutMiddleware(EnsureAppIsInstalled::class);
        $this->actingAs($this->root());
        [$customer, $site] = $this->customerWithSiteService();

        $this->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee($site->name)
            ->assertDontSee('connettività', false)
            ->assertDontSee('PPPoE')
            ->assertDontSee('RADIUS')
            ->assertDontSee('Servizio di prova')
            ->assertDontSee('Zabbix');
        $this->get(route('clients.index'))->assertOk()->assertDontSee('Servizio / IP');
        $this->get(route('clients.edit', $customer))->assertOk()->assertDontSee('RADIUS')->assertDontSee('Email disponibili per il report');
        $this->get(route('diagnostics.show', $customer))->assertNotFound();
        $this->patch(route('clients.sites.diagnostics.update', [$customer, $site]), ['radius_username' => 'altro'])->assertNotFound();
    }

    public function test_with_the_isp_plugins_the_customer_page_shows_connectivity(): void
    {
        [$customer] = $this->customerWithSiteService();

        $this->actingAs($this->root())->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Sedi e connettività')
            ->assertSee('Connettività IP')
            ->assertSee('Servizio di prova')
            ->assertDontSee('Zabbix');
    }

    /** @return array{Customer, CustomerSite} */
    private function customerWithSiteService(): array
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create(['radius_username' => 'sede@example.test']);
        SiteAssignment::factory()->create(['customer_site_id' => $site->id, 'label' => 'Servizio di prova']);

        return [$customer, $site];
    }

    /**
     * Su un database server migrate:fresh, lanciato da una nuova connessione,
     * resta in attesa della transazione aperta dal test. La si chiude prima e
     * il test successivo ricrea lo schema con tutti i plugin.
     */
    private function leaveTestTransaction(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::rollBack(0);
        DB::disconnect();
        RefreshDatabaseState::$migrated = false;
    }

    /** Riavvia l'applicazione come farebbe una nuova richiesta. */
    private function restartWithoutPlugins(): void
    {
        $this->state()->save([]);
        $this->refreshApplication();
        Queue::fake();

        // Le relazioni aggiunte dai plugin sono statiche e in un test
        // sopravvivono al riavvio, a differenza di una vera richiesta.
        (fn () => static::$relationResolvers = [])->bindTo(null, Model::class)();
    }

    private function root(): User
    {
        return User::factory()->create(['role' => 'root']);
    }

    private function plugins(): PluginRepository
    {
        return $this->app->make(PluginRepository::class);
    }

    private function state(): PluginState
    {
        return $this->app->make(PluginState::class);
    }
}
