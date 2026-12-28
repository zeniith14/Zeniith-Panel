<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\Plugins\HoldJobsOfDisabledPlugins;
use App\Support\Plugins\PluginRepository;
use App\Support\Plugins\PluginState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Jobs\Job;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Mockery;
use Modules\Billing\BillingServiceProvider;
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

    public function test_every_plugin_is_active_when_no_choice_was_ever_made(): void
    {
        $this->assertNotEmpty($this->plugins()->all());
        $this->assertCount(0, $this->plugins()->disabled());
        $this->assertContains(BillingServiceProvider::class, $this->app->make(PackageManifest::class)->providers());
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
            route('work-orders.index'),
            route('documents.index'),
            route('assets.index'),
            route('admin.users.index'),
            route('admin.roles.create'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_plugin_adds_its_own_menu_entry_and_permissions(): void
    {
        $path = storage_path('framework/testing/plugin-di-prova');
        File::ensureDirectoryExists($path);
        File::put($path.'/composer.json', '{"name": "prova/plugin"}');
        File::put($path.'/plugin.json', json_encode([
            'name' => 'Plugin di prova',
            'description' => 'Prova',
            'permissions' => ['prova' => ['label' => 'Prova', 'actions' => ['view' => 'Vedere']]],
            'menu' => [['label' => 'Voce di prova', 'route' => 'dashboard', 'permission' => 'prova.view']],
        ]));
        $this->app->instance(PluginRepository::class, new PluginRepository(['prova/plugin' => $path], $this->state()));

        try {
            $this->assertContains('prova.view', PermissionCatalog::allPermissionNames());
            $this->actingAs($this->root())->get(route('admin.plugins.index'))
                ->assertOk()
                ->assertSee('aria-label="Voce di prova"', false);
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
