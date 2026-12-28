<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified_with_the_correct_code(): void
    {
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();
        $user->refresh();

        $response = $this->actingAs($user)->post('/verify-email', [
            'code' => $user->verification_code,
        ]);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_email_is_not_verified_with_an_incorrect_code(): void
    {
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();

        $this->actingAs($user)->post('/verify-email', [
            'code' => '000000',
        ]);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_is_not_verified_with_an_expired_code(): void
    {
        $user = User::factory()->unverified()->create();
        $user->sendEmailVerificationNotification();
        $user->refresh();

        $code = $user->verification_code;
        $user->forceFill(['verification_code_expires_at' => now()->subMinute()])->save();

        $this->actingAs($user)->post('/verify-email', [
            'code' => $code,
        ]);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
