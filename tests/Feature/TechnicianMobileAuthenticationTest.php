<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianMobileAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_can_get_a_mobile_access_token_without_a_web_permission(): void
    {
        $technician = User::factory()->create(['password' => 'password']);

        $this->postJson('/api/technician/auth/login', [
            'email' => $technician->email,
            'password' => 'password',
            'device_name' => 'Android aziendale',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name']]);
    }
}
