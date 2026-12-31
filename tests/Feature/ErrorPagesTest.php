<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_is_in_italian_and_offers_a_way_out(): void
    {
        User::factory()->create(['role' => 'root']);

        $this->get('/pagina-che-non-esiste')
            ->assertNotFound()
            ->assertSee('Pagina non trovata')
            ->assertSee('Torna indietro')
            ->assertSee('Vai alla pagina iniziale');
    }

    public function test_a_page_without_permission_hides_the_technical_message(): void
    {
        User::factory()->create(['role' => 'root']);

        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('documents.upload.create'))
            ->assertForbidden()
            ->assertSee('Non hai il permesso')
            ->assertSee('Torna indietro')
            ->assertDontSee('right permissions');
    }

    public function test_a_blocked_demo_action_says_so_and_goes_back(): void
    {
        config(['demo.enabled' => true]);
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)
            ->from(route('profile.edit'))
            ->put(route('password.update'), [])
            ->assertForbidden()
            ->assertSee('Nella demo non si può')
            ->assertSee('Questa azione è disattivata.')
            ->assertSee('href="'.route('profile.edit').'"', false);
    }
}
