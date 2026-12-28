<?php

namespace Tests\Feature;

use App\Models\CustomerSite;
use App\Models\SystemAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemAlertWorkOrderControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_users_who_can_assign_work_orders_can_convert_an_alert(): void
    {
        $alert = SystemAlert::factory()->create();
        $site = CustomerSite::factory()->for($alert->customer)->create();
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->post(route('system-alerts.work-order', $alert), [
            'customer_site_id' => $site->id,
            'title' => 'Non autorizzato',
        ])->assertForbidden();

        $this->assertDatabaseMissing('work_orders', ['title' => 'Non autorizzato']);
    }

    public function test_an_alert_is_converted_to_exactly_one_work_order(): void
    {
        $alert = SystemAlert::factory()->create(['severity' => 'critical']);
        $site = CustomerSite::factory()->for($alert->customer)->create();
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('work_orders.assign');
        $payload = ['customer_site_id' => $site->id, 'title' => 'Intervento da alert'];

        $this->actingAs($user)->post(route('system-alerts.work-order', $alert), $payload)->assertRedirect();
        $this->actingAs($user)->post(route('system-alerts.work-order', $alert), $payload)->assertStatus(409);

        $this->assertDatabaseCount('work_orders', 1);
        $this->assertDatabaseHas('system_alerts', ['id' => $alert->id, 'status' => 'converted']);
        $this->assertDatabaseHas('work_orders', ['title' => 'Intervento da alert', 'priority' => 'urgent']);
    }
}
