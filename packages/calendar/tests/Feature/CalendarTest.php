<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Calendar\Models\Event;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_events_hide_their_title_from_colleagues(): void
    {
        $this->travelTo('2026-06-10 10:00 UTC');
        $worker = User::factory()->create();
        $worker->givePermissionTo('calendar.use');
        $this->actingAs($worker)->post(route('calendar.store'), ['title' => 'Visita riservata', 'starts_at' => '2026-06-11T09:00', 'ends_at' => '2026-06-11T10:00', 'is_private' => 1])->assertSessionHasNoErrors();
        $event = Event::query()->sole();
        $this->get(route('calendar.index'))->assertOk()->assertSee('Impegno privato');

        $boss = User::factory()->create(['role' => 'root']);
        $this->actingAs($boss)->get(route('calendar.index', ['user_id' => $worker->id]))->assertOk()->assertSee('Impegno privato')->assertDontSee('Visita riservata');
        $this->delete(route('calendar.destroy', $event->id))->assertForbidden();

        $other = User::factory()->create();
        $other->givePermissionTo('calendar.use');
        $this->actingAs($other)->get(route('calendar.index', ['user_id' => $worker->id]))->assertDontSee('Impegno privato');
    }
}
