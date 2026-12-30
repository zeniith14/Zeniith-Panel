<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Repairs\Models\Repair;
use Tests\TestCase;

class RepairTest extends TestCase
{
    use RefreshDatabase;

    public function test_repair_goes_through_its_states_and_is_invoiced_once(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $rate = TaxRate::query()->where('is_default', true)->first() ?? TaxRate::factory()->create(['rate' => 22, 'is_default' => true]);

        $this->actingAs($user)->post(route('repairs.store'), ['customer_id' => $customer->id, 'device' => 'Stampante di prova', 'problem' => 'Non si accende'])->assertSessionHasNoErrors();
        $repair = Repair::query()->sole();
        $this->assertStringStartsWith('RIP-', $repair->number);
        $this->post(route('repairs.parts.store', $repair), ['description' => 'Alimentatore', 'quantity' => '2', 'unit_price' => '10', 'tax_rate_id' => $rate->id])->assertSessionHasNoErrors();

        $this->post(route('repairs.invoice', $repair))->assertSessionHasErrors('invoice');
        $this->post(route('repairs.move', $repair), ['status' => 'done'])->assertSessionHasErrors('status');
        foreach (['confirmed', 'in_progress', 'done'] as $status) {
            $this->post(route('repairs.move', $repair), ['status' => $status])->assertSessionHasNoErrors();
        }
        $this->post(route('repairs.parts.store', $repair), ['description' => 'Tardi', 'quantity' => '1'])->assertStatus(422);

        $this->post(route('repairs.invoice', $repair))->assertSessionHasNoErrors();
        $this->assertNotNull($repair->fresh()->invoice_id);
        $this->post(route('repairs.invoice', $repair))->assertSessionHasErrors('invoice');
        $this->get(route('repairs.show', $repair))->assertOk()->assertSee('Alimentatore');
        $this->get(route('repairs.index', ['status' => 'done', 'search' => 'stampante']))->assertSee($repair->number);
    }
}
