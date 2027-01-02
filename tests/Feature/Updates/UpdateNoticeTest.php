<?php

namespace Tests\Feature\Updates;

use App\Models\User;
use App\Support\Updates\HostSystem;
use App\Support\Updates\UpdateChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UpdateNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $folder = storage_path('framework/testing/updates');
        File::deleteDirectory($folder);
        File::makeDirectory($folder, recursive: true);

        File::put($folder.'/VERSION', "1.0.0\n");

        config([
            'updates.enabled' => true,
            'updates.version_file' => $folder.'/VERSION',
            'updates.host_file' => $folder.'/host.json',
            'updates.status_file' => $folder.'/status.json',
            'demo.enabled' => false,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('framework/testing/updates'));

        parent::tearDown();
    }

    public function test_only_the_administrator_sees_the_new_version_with_the_command_for_the_host_system(): void
    {
        app(HostSystem::class)->record('linux', 'Ubuntu 24.04 LTS');
        $this->fakeRelease('v1.1.0', 'Novità di prova');
        $this->artisan('panel:check-updates')->assertSuccessful();

        $this->actingAs(User::factory()->create(['role' => 'root']))->get(route('dashboard'))
            ->assertSee('È disponibile la versione 1.1.0')
            ->assertSee('Ubuntu 24.04 LTS')
            ->assertSee('sh panel.sh update')
            ->assertDontSee('panel.ps1')
            ->assertSee('Novità di prova');

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertDontSee('È disponibile la versione');
    }

    public function test_the_command_follows_the_host_system(): void
    {
        $this->assertSame(['sh panel.sh update', '.\panel.ps1 update'], app(HostSystem::class)->updateCommands());

        app(HostSystem::class)->record('windows', 'Windows 11 Home');

        $this->assertSame(['.\panel.ps1 update'], app(HostSystem::class)->updateCommands());
    }

    public function test_nothing_is_announced_when_up_to_date(): void
    {
        $this->fakeRelease('v1.0.0');
        app(UpdateChecker::class)->check();

        $this->assertNull(app(UpdateChecker::class)->available());
    }

    public function test_the_notice_disappears_after_the_panel_is_updated(): void
    {
        $this->fakeRelease('v1.10.0');
        app(UpdateChecker::class)->check();
        $this->assertSame('1.10.0', app(UpdateChecker::class)->available()['version']);

        File::put(config('updates.version_file'), "1.10.0\n");

        $this->assertNull(app(UpdateChecker::class)->available());
    }

    public function test_github_is_asked_once_a_day_and_a_failure_keeps_the_last_answer(): void
    {
        Http::fakeSequence('api.github.com/*')
            ->push(['tag_name' => 'v1.1.0'])
            ->push([], 500);

        app(UpdateChecker::class)->check();
        app(UpdateChecker::class)->check();
        Http::assertSentCount(1);

        $this->travel(25)->hours();
        app(UpdateChecker::class)->check();

        Http::assertSentCount(2);
        $this->assertSame('1.1.0', app(UpdateChecker::class)->available()['version']);
    }

    public function test_no_published_version_means_no_notice(): void
    {
        Http::fake(['api.github.com/*' => Http::response(['message' => 'Not Found'], 404)]);

        app(UpdateChecker::class)->check();
        app(UpdateChecker::class)->check();

        Http::assertSentCount(1);
        $this->assertNull(app(UpdateChecker::class)->available());
    }

    public function test_github_is_not_contacted_when_the_check_is_off(): void
    {
        Http::fake();

        config(['updates.enabled' => false]);
        app(UpdateChecker::class)->check();

        config(['updates.enabled' => true, 'demo.enabled' => true]);
        app(UpdateChecker::class)->check();

        Http::assertNothingSent();
    }

    public function test_the_scripts_can_only_record_a_known_system(): void
    {
        $this->artisan('panel:record-host', ['--system' => 'amiga'])->assertFailed();
        $this->artisan('panel:record-host', ['--system' => 'macos', '--name' => 'macOS 15'])->assertSuccessful();

        $this->assertSame('macOS 15', app(HostSystem::class)->name());
    }

    public function test_the_shipped_version_number_is_readable(): void
    {
        config(['updates.version_file' => base_path('VERSION')]);

        $this->assertNotNull(app(UpdateChecker::class)->installed());
    }

    private function fakeRelease(string $tag, string $notes = ''): void
    {
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => $tag, 'body' => $notes])]);
    }
}
