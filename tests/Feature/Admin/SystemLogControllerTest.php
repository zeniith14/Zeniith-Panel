<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SystemLogControllerTest extends TestCase
{
    use RefreshDatabase;

    private ?string $originalLogContent = null;

    protected function setUp(): void
    {
        parent::setUp();

        $path = storage_path('logs/laravel.log');
        $this->originalLogContent = File::exists($path) ? File::get($path) : null;
    }

    protected function tearDown(): void
    {
        $path = storage_path('logs/laravel.log');
        $secondaryPath = storage_path('logs/system-test.log');

        if ($this->originalLogContent === null) {
            File::exists($path) && File::delete($path);
        } else {
            File::put($path, $this->originalLogContent);
        }
        File::exists($secondaryPath) && File::delete($secondaryPath);

        parent::tearDown();
    }

    public function test_non_root_user_cannot_access_system_logs(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('system.logs.index'))->assertForbidden();
    }

    public function test_root_sees_recent_log_entries_newest_first(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/laravel.log'), implode("\n", [
            '[2026-09-14 10:00:00] production.INFO: Prima riga',
            '[2026-09-14 10:05:00] production.ERROR: Ultima riga',
        ])."\n");

        $response = $this->actingAs($root)->get(route('system.logs.index'));

        $response->assertOk();
        $response->assertSeeInOrder(['Ultima riga', 'Prima riga']);
    }

    public function test_it_filters_by_level_and_search_text(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/laravel.log'), implode("\n", [
            '[2026-09-14 10:00:00] production.INFO: Sincronizzazione ok',
            '[2026-09-14 10:05:00] production.ERROR: relay non raggiungibile',
        ])."\n");

        $response = $this->actingAs($root)->get(route('system.logs.index', ['level' => 'error']));
        $response->assertOk();
        $response->assertSee('relay non raggiungibile');
        $response->assertDontSee('Sincronizzazione ok');

        $response = $this->actingAs($root)->get(route('system.logs.index', ['q' => 'sincronizzazione']));
        $response->assertOk();
        $response->assertSee('Sincronizzazione ok');
        $response->assertDontSee('relay non raggiungibile');
    }

    public function test_root_can_choose_which_log_file_to_read(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/laravel.log'), "[2026-09-14 10:00:00] production.ERROR: Errore Laravel\n");
        File::put(storage_path('logs/system-test.log'), "Riga sistema uno\nRiga sistema due\n");

        $response = $this->actingAs($root)->get(route('system.logs.index', ['log' => 'system-test.log']));

        $response->assertOk();
        $response->assertSee('system-test.log');
        $response->assertSee('Riga sistema due');
        $response->assertDontSee('Errore Laravel');
    }

    public function test_it_rejects_unknown_log_files(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)
            ->get(route('system.logs.index', ['log' => '../.env']))
            ->assertSessionHasErrors('log');
    }
}
