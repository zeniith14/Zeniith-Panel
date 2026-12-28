<?php

namespace Tests\Feature;

use Modules\IspNetwork\Models\FreeRadiusServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreeRadiusSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithEditPermission(): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('freeradius_settings.view', 'freeradius_settings.edit');

        return $user;
    }

    public function test_a_new_server_is_created_with_an_automatic_name(): void
    {
        $user = $this->userWithEditPermission();

        $response = $this->actingAs($user)->post(route('settings.freeradius.save'), [
            'enabled' => '1',
            'host' => 'rad01.zeniith.it',
            'port' => '3306',
            'database' => 'radius',
            'username' => 'radius_ro',
            'password' => 'segreto',
        ]);

        $response->assertRedirect(route('settings.freeradius'));
        $this->assertDatabaseHas('freeradius_servers', [
            'name' => 'Nuovo Radius',
            'host' => 'rad01.zeniith.it',
            'enabled' => true,
        ]);
    }

    public function test_editing_a_server_without_retyping_the_password_keeps_the_existing_one(): void
    {
        $user = $this->userWithEditPermission();
        $server = FreeRadiusServer::factory()->create(['name' => 'Radius Sede Nord', 'password' => 'password-originale']);

        $response = $this->actingAs($user)->post(route('settings.freeradius.save'), [
            'server_id' => $server->id,
            'name' => 'Radius Sede Nord',
            'enabled' => '1',
            'host' => $server->host,
            'port' => $server->port,
            'database' => $server->database,
            'username' => $server->username,
            'password' => '', // lasciato vuoto di proposito
        ]);

        $response->assertRedirect(route('settings.freeradius'));
        $this->assertSame('password-originale', $server->fresh()->password);
    }

    public function test_two_servers_cannot_share_the_same_name(): void
    {
        $user = $this->userWithEditPermission();
        FreeRadiusServer::factory()->create(['name' => 'Radius Sede Nord']);
        $other = FreeRadiusServer::factory()->create(['name' => 'Radius Sede Sud']);

        $response = $this->actingAs($user)->post(route('settings.freeradius.save'), [
            'server_id' => $other->id,
            'name' => 'Radius Sede Nord',
            'host' => 'irrilevante',
            'port' => '3306',
            'database' => 'irrilevante',
            'username' => 'irrilevante',
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertSame('Radius Sede Sud', $other->fresh()->name);
    }

    public function test_connection_test_shows_a_generic_message_instead_of_the_raw_database_error(): void
    {
        $user = $this->userWithEditPermission();

        $response = $this->actingAs($user)->post(route('settings.freeradius.test'), [
            'host' => '127.0.0.1',
            'port' => '1', // porta quasi certamente chiusa: la connessione fallirà
            'database' => 'radius',
            'username' => 'radius_ro',
            'password' => 'qualcosa',
        ]);

        $response->assertSessionHas('test_error');
        $message = session('test_error');

        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('qualcosa', $message);
        $this->assertStringContainsString('Verifica host, porta, credenziali', $message);
    }

    public function test_connection_test_requires_a_password_when_none_is_saved(): void
    {
        $user = $this->userWithEditPermission();

        $response = $this->actingAs($user)->post(route('settings.freeradius.test'), [
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'radius',
            'username' => 'radius_ro',
        ]);

        $response->assertSessionHas('test_error', 'Inserisci la password per eseguire il test.');
    }

    public function test_a_server_can_be_deleted(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('freeradius_settings.view', 'freeradius_settings.delete');
        $server = FreeRadiusServer::factory()->create();

        $response = $this->actingAs($user)->delete(route('settings.freeradius.destroy', $server));

        $response->assertRedirect(route('settings.freeradius'));
        $this->assertDatabaseMissing('freeradius_servers', ['id' => $server->id]);
    }

    public function test_a_user_without_permission_cannot_save_a_server(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($user)->post(route('settings.freeradius.save'), [
            'host' => 'rad01.zeniith.it',
            'port' => '3306',
            'database' => 'radius',
            'username' => 'radius_ro',
        ]);

        $response->assertForbidden();
    }
}
