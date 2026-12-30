<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Maintenance\Models\Equipment;
use Modules\Maintenance\Models\MaintenanceRequest;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_are_private_to_their_authors_and_preventive_ones_are_created_once(): void
    {
        $this->travelTo('2026-06-10 10:00 UTC');
        $worker = User::factory()->create();
        $worker->givePermissionTo('maintenance.use');
        $other = User::factory()->create();
        $other->givePermissionTo('maintenance.use');
        $this->actingAs($worker)->post(route('maintenance.store'), ['title' => 'Stampante bloccata'])->assertSessionHasNoErrors();
        $request = MaintenanceRequest::query()->sole();
        $this->get(route('maintenance.index'))->assertSee('Stampante bloccata');
        $this->actingAs($other)->get(route('maintenance.index'))->assertDontSee('Stampante bloccata');
        $this->put(route('maintenance.update', $request->id), ['stage' => 'repaired'])->assertForbidden();

        $manager = User::factory()->create(['role' => 'root']);
        $this->actingAs($manager)->put(route('maintenance.update', $request->id), ['stage' => 'repaired'])->assertSessionHasNoErrors();
        $this->assertNotNull($request->fresh()->closed_at);
        $this->post(route('maintenance.equipment.store'), ['name' => 'Compressore', 'period_days' => 30])->assertSessionHasErrors('next_on');
        $this->post(route('maintenance.equipment.store'), ['name' => 'Compressore', 'period_days' => 30, 'next_on' => '2026-04-01', 'is_active' => 1])->assertSessionHasNoErrors();

        $this->artisan('maintenance:preventive')->assertSuccessful();
        $this->artisan('maintenance:preventive')->assertSuccessful();
        $this->assertSame(1, MaintenanceRequest::query()->where('kind', 'preventive')->count());
        $this->assertSame('2026-06-30', Equipment::query()->sole()->next_on->toDateString());
    }
}
