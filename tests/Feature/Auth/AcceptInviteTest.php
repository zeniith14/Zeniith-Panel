<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AcceptInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_valid_invite_link_shows_the_set_password_form(): void
    {
        $user = User::factory()->create();
        Notification::fake();
        $token = $user->issueInviteToken();

        $this->get(route('invite.accept', $token))
            ->assertOk()
            ->assertSee($user->email);
    }

    public function test_an_unknown_token_redirects_to_login_with_a_message(): void
    {
        $this->get(route('invite.accept', 'token-inesistente'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');
    }

    public function test_an_expired_invite_redirects_to_login(): void
    {
        $user = User::factory()->create();
        Notification::fake();
        $token = $user->issueInviteToken();
        $user->forceFill(['invite_token_expires_at' => now()->subDay()])->save();

        $this->get(route('invite.accept', $token))
            ->assertRedirect(route('login'));
    }

    public function test_accepting_the_invite_sets_the_password_verifies_the_email_and_logs_in(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        Notification::fake();
        $token = $user->issueInviteToken();

        $response = $this->post(route('invite.store', $token), [
            'password' => 'una-password-sicura-123',
            'password_confirmation' => 'una-password-sicura-123',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user->fresh());

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertFalse($fresh->hasPendingInvite());
        $this->assertTrue(Hash::check('una-password-sicura-123', $fresh->password));
    }

    public function test_the_invite_token_cannot_be_reused_after_being_consumed(): void
    {
        $user = User::factory()->create();
        Notification::fake();
        $token = $user->issueInviteToken();

        $this->post(route('invite.store', $token), [
            'password' => 'una-password-sicura-123',
            'password_confirmation' => 'una-password-sicura-123',
        ]);

        $this->post('/logout');

        $second = $this->post(route('invite.store', $token), [
            'password' => 'unaltra-password-123',
            'password_confirmation' => 'unaltra-password-123',
        ]);

        $second->assertRedirect(route('login'));
    }

    public function test_mismatched_password_confirmation_is_rejected(): void
    {
        $user = User::factory()->create();
        Notification::fake();
        $token = $user->issueInviteToken();

        $this->post(route('invite.store', $token), [
            'password' => 'una-password-sicura-123',
            'password_confirmation' => 'non-coincide',
        ])->assertSessionHasErrors('password');

        $this->assertTrue($user->fresh()->hasPendingInvite());
    }
}
