<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Lunch\Models\Dish;
use Modules\Lunch\Models\Order;
use Tests\TestCase;

class LunchTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_close_at_the_chosen_time_and_keep_their_price(): void
    {
        config(['app.display_timezone' => 'Europe/Rome']);
        $this->travelTo('2026-06-10 07:00 UTC');
        $user = User::factory()->create(['role' => 'root']);
        $this->actingAs($user)->post(route('lunch.dishes.store'), ['served_on' => '2026-06-10', 'name' => 'Pasta di prova', 'price' => '7.50', 'order_by' => '11:00'])->assertSessionHasNoErrors();
        $dish = Dish::query()->sole();
        $this->post(route('lunch.order', $dish->id), ['quantity' => 2])->assertSessionHasNoErrors();
        $dish->update(['price' => '9']);
        $this->get(route('lunch.index'))->assertOk()->assertSee('15,00');

        $this->travelTo('2026-06-10 09:01 UTC');
        $this->post(route('lunch.order', $dish->id), ['quantity' => 0])->assertSessionHasErrors('quantity');
        $this->assertSame(1, Order::query()->count());
    }
}
