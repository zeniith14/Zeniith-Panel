<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Rental\Models\Asset;
use Modules\Rental\Models\Rental;
use Tests\TestCase;

class RentalTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_overlaps_late_return_is_charged_and_invoiced_once(): void
    {
        $this->travelTo('2026-06-10 10:00 UTC');
        $user = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $rate = TaxRate::query()->first() ?? TaxRate::factory()->create();
        $this->actingAs($user)->post(route('rental.assets.store'), ['name' => 'Proiettore', 'daily_price' => '15', 'tax_rate_id' => $rate->id, 'is_active' => 1])->assertSessionHasNoErrors();
        $asset = Asset::query()->sole();
        $booking = fn (string $from, string $to) => $this->post(route('rental.store'), ['asset_id' => $asset->id, 'customer_id' => $customer->id, 'starts_on' => $from, 'ends_on' => $to]);

        $booking('2026-06-10', '2026-06-12')->assertSessionHasNoErrors();
        $booking('2026-06-12', '2026-06-14')->assertSessionHasErrors('asset_id');
        $booking('2026-06-20', '2026-06-21')->assertSessionHasNoErrors();
        $rental = Rental::query()->orderBy('id')->first();
        $this->post(route('rental.invoice', $rental->id))->assertSessionHasErrors('invoice');
        $this->post(route('rental.move', $rental->id), ['action' => 'deliver'])->assertSessionHasNoErrors();

        $this->travelTo('2026-06-14 10:00 UTC');
        $booking('2026-06-13', '2026-06-13')->assertSessionHasErrors('asset_id');
        $this->get(route('rental.index'))->assertOk()->assertSee('In ritardo');
        $this->post(route('rental.move', $rental->id), ['action' => 'return'])->assertSessionHasNoErrors();
        $this->assertSame([5, '75.00'], [$rental->fresh()->days(), $rental->fresh()->total()]);
        $this->post(route('rental.invoice', $rental->id))->assertSessionHasNoErrors();
        $this->post(route('rental.invoice', $rental->id))->assertSessionHasErrors('invoice');
    }
}
