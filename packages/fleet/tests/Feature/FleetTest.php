<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fleet\Models\Deadline;
use Modules\Fleet\Models\Vehicle;
use Tests\TestCase;

class FleetTest extends TestCase
{
    use RefreshDatabase;

    public function test_vehicle_recurring_deadline_and_service_costs(): void
    {
        $this->travelTo('2026-06-10 10:00 UTC');
        $manager = User::factory()->create(['role' => 'root']);
        $this->actingAs($manager)->post(route('fleet.store'), ['plate' => 'ab 123 cd', 'model' => 'Furgone Prova', 'odometer' => 1000, 'is_active' => 1])->assertSessionHasNoErrors();
        $vehicle = Vehicle::query()->sole();
        $this->assertSame('AB123CD', $vehicle->plate);
        $this->post(route('fleet.store'), ['plate' => 'AB123CD', 'model' => 'Doppio', 'odometer' => 1])->assertSessionHasErrors('plate');

        $this->post(route('fleet.deadlines.store', $vehicle->id), ['kind' => 'insurance', 'due_on' => '2026-06-30', 'repeat_months' => 12]);
        $deadline = Deadline::query()->sole();
        $this->get(route('fleet.index'))->assertOk()->assertSee('Scadenze entro 30 giorni');
        $this->post(route('fleet.deadlines.done', $deadline->id));
        $this->post(route('fleet.deadlines.done', $deadline->id));
        $this->assertSame(['2026-06-30', '2027-06-30'], Deadline::query()->orderBy('due_on')->get()->map(fn ($row) => $row->due_on->toDateString())->all());

        $this->post(route('fleet.services.store', $vehicle->id), ['performed_on' => '2026-06-01', 'description' => 'Gomme', 'cost' => '320.50', 'odometer' => 900]);
        $this->assertSame(1000, $vehicle->fresh()->odometer);
        $this->get(route('fleet.show', $vehicle->id))->assertOk()->assertSee('320,50');

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('fleet.view');
        $this->actingAs($viewer)->get(route('fleet.show', $vehicle->id))->assertOk();
        $this->post(route('fleet.store'), [])->assertForbidden();
    }
}
