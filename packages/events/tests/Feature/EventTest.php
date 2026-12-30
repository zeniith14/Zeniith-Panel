<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Events\Models\Event;
use Modules\Events\Models\Registration;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_respects_seats(): void
    {
        $this->travelTo('2026-06-10 10:00 UTC');
        $user = User::factory()->create(['role' => 'root']);
        $this->actingAs($user)->post(route('events.store'), ['name' => 'Giornata di prova', 'starts_at' => '2026-07-01T10:00', 'seats' => 1, 'is_published' => 1])->assertSessionHasNoErrors();
        $event = Event::query()->sole();
        auth()->logout();

        $this->get(route('event-page.show', $event->slug))->assertOk()->assertSee('Posti liberi: 1');
        $this->post(route('event-page.register', $event->slug), ['name' => 'Anna Prova', 'email' => 'Anna@example.test'])->assertSessionHasNoErrors();
        $this->post(route('event-page.register', $event->slug), ['name' => 'Anna Prova', 'email' => 'anna@example.test'])->assertSessionHasNoErrors();
        $this->post(route('event-page.register', $event->slug), ['name' => 'Bruno Prova', 'email' => 'bruno@example.test'])->assertSessionHasErrors('name');
        $registration = Registration::query()->sole();

        $this->actingAs($user)->put(route('events.registrations.update', [$event->id, $registration->id]), ['status' => 'cancelled']);
        auth()->logout();
        $this->post(route('event-page.register', $event->slug), ['name' => 'Bruno Prova', 'email' => 'bruno@example.test'])->assertSessionHasNoErrors();
        $this->assertSame(1, $event->fresh()->taken());

        $this->travelTo('2026-08-01 10:00 UTC');
        $this->post(route('event-page.register', $event->slug), ['name' => 'Carla Prova', 'email' => 'carla@example.test'])->assertNotFound();
    }
}
