<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetworkStatusControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get(route('network-status.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_verified_user_can_view_the_network_overview(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('network_status.view');
        $site = CustomerSite::factory()->create(['status' => 'active']);
        SiteAssignment::factory()->for($site, 'site')->create(['status' => 'error']);
        WorkOrder::factory()->for($site, 'site')->create(['status' => 'scheduled']);

        $response = $this->actingAs($user)->get(route('network-status.index'));

        $response
            ->assertOk()
            ->assertSee('Network Status')
            ->assertSee('Allarmi servizi')
            ->assertSee('Workorder aperti');
    }
}
