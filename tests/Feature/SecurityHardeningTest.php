<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\MobileAccessToken;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\EnvFileWriter;
use App\Support\InstallationStatus;
use Database\Seeders\DatabaseSeeder;
use Dotenv\Dotenv;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_installer_stays_closed_when_the_database_does_not_answer(): void
    {
        $marker = sys_get_temp_dir().'/zn-installed-'.Str::random(8);
        config(['app.installed_marker' => $marker]);
        User::factory()->create(['role' => 'root']);
        $this->assertTrue(InstallationStatus::isInstalled());

        $original = config('database.default');
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => __DIR__, 'prefix' => ''],
            'database.default' => 'broken',
        ]);

        try {
            // Un file che non c'è più è un azzeramento voluto.
            config(['database.connections.broken.database' => $marker.'.sqlite']);
            $this->assertFalse(InstallationStatus::isInstalled());

            // Un server che non risponde è un guasto.
            DB::purge('broken');
            config(['database.connections.broken' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x']]);
            $this->assertTrue(InstallationStatus::isInstalled());

            unlink($marker);
            $this->assertFalse(InstallationStatus::isInstalled());
        } finally {
            config(['database.default' => $original]);
            @unlink($marker);
        }
    }

    public function test_env_values_are_read_back_exactly_and_cannot_add_lines(): void
    {
        $original = base_path();
        $directory = sys_get_temp_dir().'/zn-env-'.Str::random(8);
        mkdir($directory);
        file_put_contents($directory.'/.env', "ZN_TEST_PASSWORD=old\n");
        $this->app->setBasePath($directory);
        $value = 'a\\" ${APP_KEY} $1 \\1 \'x\' #y';

        try {
            EnvFileWriter::set(['ZN_TEST_PASSWORD' => $value]);
            $this->assertSame($value, Dotenv::parse(file_get_contents($directory.'/.env'))['ZN_TEST_PASSWORD']);

            $this->expectException(\InvalidArgumentException::class);
            EnvFileWriter::set(['ZN_TEST_PASSWORD' => "x\nAPP_DEBUG=true"]);
        } finally {
            $this->app->setBasePath($original);
            putenv('ZN_TEST_PASSWORD');
            unset($_ENV['ZN_TEST_PASSWORD'], $_SERVER['ZN_TEST_PASSWORD']);
            unlink($directory.'/.env');
            rmdir($directory);
        }
    }

    public function test_the_reset_link_ignores_the_host_sent_by_the_caller(): void
    {
        Notification::fake();
        config(['app.url' => 'https://panel.example.com']);
        $user = User::factory()->create();

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->post('http://evil.example.net/forgot-password', ['email' => $user->email], ['X-Forwarded-Host' => 'evil.example.net']);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->assertStringStartsWith('https://panel.example.com/reset-password/', $notification->toMail($user)->actionUrl);

            return true;
        });
    }

    public function test_forgot_password_answers_the_same_for_an_unknown_address(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        Notification::assertNothingSent();
    }

    public function test_mobile_login_is_throttled_and_tokens_end_with_the_password(): void
    {
        $user = User::factory()->create();
        $login = fn (string $password) => $this->postJson('/api/technician/auth/login', ['email' => $user->email, 'password' => $password, 'device_name' => 'telefono']);

        $login('password')->assertOk();
        $this->assertSame(1, MobileAccessToken::query()->count());

        $user->update(['password' => 'un-altra-password']);
        $this->assertSame(0, MobileAccessToken::query()->count());

        foreach (range(1, 5) as $attempt) {
            $login('sbagliata')->assertStatus(422);
        }
        $login('sbagliata')->assertStatus(429);
    }

    public function test_an_intervention_report_needs_a_visible_work_order(): void
    {
        $technician = User::factory()->create(['role' => 'user']);
        $technician->givePermissionTo('intervention_reports.create');
        $order = WorkOrder::factory()->for(CustomerSite::factory(), 'site')->create(['status' => 'scheduled']);

        $this->actingAs($technician)->get(route('intervention-reports.create', $order))->assertNotFound();
        $this->actingAs($technician)->post(route('intervention-reports.store', $order), [
            'summary' => 'x', 'technician_signature' => 'x',
        ])->assertNotFound();
        $this->assertSame('scheduled', $order->fresh()->status);
    }

    public function test_changing_a_server_address_asks_for_its_secret_again(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $site = CustomerSite::factory()->create(['zabbix_url' => 'https://zabbix.example.com', 'zabbix_auth_token' => 'token-finto']);
        $url = route('clients.sites.diagnostics.update', [$site->customer, $site]);

        $this->actingAs($user)->patch($url, ['zabbix_url' => 'https://other.example.net'])
            ->assertSessionHasErrors('zabbix_auth_token');
        $this->assertSame('https://zabbix.example.com', $site->fresh()->zabbix_url);

        $this->actingAs($user)->patch($url, ['zabbix_url' => 'https://other.example.net', 'zabbix_auth_token' => 'nuovo'])
            ->assertSessionHasNoErrors();
    }

    public function test_demo_data_cannot_be_seeded_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            $this->app->make(DatabaseSeeder::class)->run();
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
