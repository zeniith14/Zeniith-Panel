<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Plugins\PluginRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class DemoShowcaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['demo.enabled' => true]);
        $this->artisan('demo:prepare')->assertSuccessful();
    }

    public function test_it_fills_the_panel_with_made_up_data(): void
    {
        $this->artisan('demo:showcase')->assertSuccessful();

        $this->assertGreaterThanOrEqual(60, DB::table('customers')->whereNotNull('code')->count());
        $this->assertSame(0, DB::table('customer_sites')->whereNull('lat')->count());
        $this->assertEqualsCanonicalizing(
            ['scheduled', 'in_progress', 'completed', 'cancelled'],
            DB::table('work_orders')->distinct()->pluck('status')->all(),
        );

        foreach (['intervention_reports', 'leads', 'helpdesk_tickets', 'documents', 'invoices', 'subscriptions', 'stock_movements', 'projects', 'calendar_events', 'todo_tasks'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table);
        }

        $emails = DB::table('users')->pluck('email')->merge(DB::table('customers')->pluck('email'))->filter();
        $this->assertSame([], $emails->reject(fn (string $email) => str_ends_with($email, '@example.com'))->values()->all());

        $demo = User::query()->where('email', config('demo.email'))->firstOrFail();
        $this->assertSame('user', $demo->role);
        $this->assertSame(['Demo'], $demo->getRoleNames()->all());
    }

    public function test_the_made_up_data_is_believable(): void
    {
        $this->artisan('demo:showcase')->assertSuccessful();

        // Ogni abbonamento ha l'importo, non solo le righe.
        $type = 'Modules\\Subscriptions\\Models\\Subscription';
        $this->assertSame(
            DB::table('subscriptions')->count(),
            DB::table('document_tax_summaries')->where('lineable_type', $type)->where('taxable_total', '>', 0)->distinct()->count('lineable_id'),
        );

        // Qualche ticket in ritardo, non quasi tutti.
        $open = DB::table('helpdesk_tickets')->whereNull('resolved_at');
        $late = (clone $open)->where('resolution_due_at', '<', now())->count();
        $this->assertGreaterThan(0, $late);
        $this->assertLessThan($open->count() / 4, $late);

        $completed = DB::table('projects')->where('status', 'completed')->pluck('id');
        $this->assertNotEmpty($completed);
        $this->assertSame(0, DB::table('project_tasks')->whereIn('project_id', $completed)->whereDate('end_date', '>', today())->count());
    }

    public function test_without_isp_modules_there_are_no_line_alerts(): void
    {
        $real = app(PluginRepository::class);
        $repository = Mockery::mock($real);
        $repository->shouldReceive('isEnabled')->andReturnUsing(
            fn (string $package): bool => ! str_starts_with($package, 'panel/isp-') && $real->isEnabled($package),
        );
        $this->app->instance(PluginRepository::class, $repository);

        $this->artisan('demo:showcase')->assertSuccessful();

        $this->assertSame(0, DB::table('system_alerts')->count());
    }

    public function test_running_it_twice_adds_nothing(): void
    {
        $this->artisan('demo:showcase')->assertSuccessful();
        $count = fn (): array => array_map(
            fn (string $table): int => DB::table($table)->count(),
            ['users', 'customers', 'customer_sites', 'work_orders', 'invoices', 'helpdesk_tickets', 'stock_movements'],
        );
        $first = $count();

        $this->artisan('demo:showcase')->assertSuccessful();

        $this->assertSame($first, $count());
    }

    public function test_it_leaves_disabled_modules_alone(): void
    {
        $real = app(PluginRepository::class);
        $repository = Mockery::mock($real);
        $repository->shouldReceive('isEnabled')->andReturnUsing(
            fn (string $package): bool => $package !== 'panel/crm-pipeline' && $real->isEnabled($package),
        );
        $this->app->instance(PluginRepository::class, $repository);

        $this->artisan('demo:showcase')->assertSuccessful();

        $this->assertSame(0, DB::table('leads')->count());
        $this->assertGreaterThan(0, DB::table('customers')->count());
    }

    public function test_it_refuses_outside_demo_mode(): void
    {
        config(['demo.enabled' => false]);

        $this->artisan('demo:showcase')->assertFailed();

        $this->assertSame(0, DB::table('customers')->count());
    }

    public function test_the_demo_user_finds_the_pages_full(): void
    {
        $this->artisan('demo:showcase')->assertSuccessful();
        $demo = User::query()->where('email', config('demo.email'))->firstOrFail();

        $pages = [route('dashboard')];
        foreach (app('router')->getRoutes() as $route) {
            $name = (string) $route->getName();
            $public = ! in_array('auth', $route->gatherMiddleware(), true);

            if (in_array('GET', $route->methods(), true) && str_ends_with($name, '.index') && ! $public && $route->parameterNames() === [] && ! str_starts_with($route->uri(), 'api/')) {
                $pages[] = route($name);
            }
        }

        foreach ($pages as $page) {
            $status = $this->actingAs($demo)->get($page)->getStatusCode();
            $this->assertLessThan(500, $status, $page);
        }
    }
}
