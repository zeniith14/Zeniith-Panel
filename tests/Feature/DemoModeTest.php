<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['demo.enabled' => true]);
    }

    public function test_changes_outside_the_list_are_refused(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($root)->put(route('password.update'), [])->assertForbidden();
        $this->post('/forgot-password', ['email' => $root->email])->assertForbidden();
    }

    public function test_uploads_are_refused_even_on_allowed_actions(): void
    {
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)
            ->post(route('todo.store'), ['file' => UploadedFile::fake()->create('a.txt', 1)])
            ->assertForbidden();
    }

    public function test_visitor_logs_in_and_uses_allowed_actions(): void
    {
        $this->seed(PermissionSeeder::class);
        $admin = User::factory()->create(['role' => 'root']);

        $this->artisan('demo:prepare')->assertSuccessful();

        $this->assertFalse(Hash::check('password', $admin->refresh()->password));
        $this->post('/login', ['email' => config('demo.email'), 'password' => config('demo.password')]);
        $this->assertAuthenticated();
        $this->post(route('todo.store'), ['title' => 'Prova'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_nothing_changes_when_demo_is_off(): void
    {
        config(['demo.enabled' => false]);

        $this->post('/forgot-password', ['email' => 'nessuno@example.com'])->assertStatus(302);
    }
}
