<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered_when_the_database_is_still_empty(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_when_the_database_is_still_empty(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    /**
     * La registrazione pubblica serve solo a creare il primissimo account -
     * da quando esiste il flusso "Aggiungi persona al team" (invito da un
     * root), non deve restare aperta a chiunque una volta che il
     * gestionale ha già almeno un utente.
     */
    public function test_registration_screen_redirects_to_login_once_a_user_already_exists(): void
    {
        User::factory()->create();

        $response = $this->get('/register');

        $response->assertRedirect(route('login'));
    }

    public function test_registering_is_forbidden_once_a_user_already_exists(): void
    {
        User::factory()->create();

        $response = $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'intruso@example.com']);
    }
}
