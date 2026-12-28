<?php

namespace Tests\Feature\Console;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurgeDemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_keeps_users_untouched(): void
    {
        $user = User::factory()->create();

        $this->artisan('demo:purge', ['--force' => true])->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_purge_without_force_asks_for_confirmation_and_does_nothing_if_declined(): void
    {
        Customer::factory()->create();

        $this->artisan('demo:purge')
            ->expectsConfirmation('Vuoi continuare?', 'no')
            ->assertExitCode(0);

        $this->assertDatabaseCount('customers', 1);
    }
}
