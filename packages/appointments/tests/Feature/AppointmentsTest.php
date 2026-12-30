<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Modules\Appointments\Mail\AppointmentMail;
use Modules\Appointments\Models\Appointment;
use Modules\Appointments\Models\AppointmentType;
use Modules\Appointments\Support\CalendarFile;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private AppointmentType $type;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2027-01-11 08:00', 'Europe/Rome')); // lunedì
        $this->staff = User::factory()->create();
        $this->type = AppointmentType::factory()->create();
        $this->type->staff()->attach($this->staff);
    }

    /** @param  array<string, string>  $extra */
    private function book(string $time, array $extra = [])
    {
        return $this->post(route('booking.store', $this->type->slug), [
            'date' => '2027-01-12', 'time' => $time, 'contact_name' => 'Anna Prova', 'contact_email' => 'anna@example.test', ...$extra,
        ]);
    }

    public function test_a_visitor_books_a_free_slot_once_and_can_cancel_it(): void
    {
        Mail::fake();

        $this->get(route('booking.show', $this->type->slug))->assertOk()->assertViewHas('slots', ['09:00', '10:00', '11:00']);
        $this->book('10:00')->assertSessionHasNoErrors();
        $this->book('10:00')->assertSessionHasErrors('time');
        $this->book('15:00')->assertSessionHasErrors('time');
        $this->get(route('booking.show', ['slug' => $this->type->slug, 'date' => '2027-01-12']))->assertViewHas('slots', ['09:00', '11:00']);

        $appointment = Appointment::query()->sole();
        $this->assertSame($this->staff->id, $appointment->user_id);
        Mail::assertQueued(AppointmentMail::class, 2); // al cliente e a chi riceve

        $this->post(route('booking.cancel', $appointment))->assertForbidden();
        $this->post(url(URL::temporarySignedRoute('booking.cancel', now()->addHour(), ['appointment' => $appointment->id], absolute: false)))->assertOk()->assertSee('Annullato');
        $this->assertSame('cancelled', $appointment->fresh()->status);
    }

    public function test_private_types_and_bots_are_refused(): void
    {
        $this->book('10:00', ['website' => 'spam'])->assertSessionHasErrors('website');
        $this->type->update(['is_public' => false]);
        $this->get(route('booking.show', $this->type->slug))->assertNotFound();
        $this->book('10:00')->assertNotFound();
        $this->assertSame(0, Appointment::query()->count());
    }

    public function test_the_panel_prevents_double_booking_and_hides_others_appointments(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $data = ['appointment_type_id' => $this->type->id, 'user_id' => $this->staff->id, 'starts_at' => '2027-01-12T16:00', 'contact_name' => 'Bruno Prova'];

        $this->post(route('appointments.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('appointments.store'), [...$data, 'starts_at' => '2027-01-12T16:30'])->assertSessionHasErrors('starts_at');
        $this->get(route('appointments.index', ['week' => '2027-01-12']))->assertOk()->assertSee('Bruno Prova');

        foreach (['appointments.view', 'appointments.edit'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->actingAs(tap(User::factory()->create())->givePermissionTo('appointments.view', 'appointments.edit'));
        $this->get(route('appointments.index', ['week' => '2027-01-12']))->assertOk()->assertDontSee('Bruno Prova');
        $this->post(route('appointments.cancel', Appointment::query()->sole()))->assertForbidden();
        $this->post(route('appointments.store'), [...$data, 'starts_at' => '2027-01-13T10:00'])->assertForbidden();
        $this->get(route('appointments.types'))->assertForbidden();
    }

    public function test_a_booking_can_be_moved_and_is_remembered_the_day_before(): void
    {
        Mail::fake();
        $this->book('10:00')->assertSessionHasNoErrors();
        $appointment = Appointment::query()->sole();
        $signed = fn (string $route): string => url(URL::temporarySignedRoute($route, now()->addHour(), ['appointment' => $appointment->id], absolute: false));

        $this->artisan('appointments:remind')->assertSuccessful();
        $this->artisan('appointments:remind')->assertSuccessful();
        Mail::assertQueued(AppointmentMail::class, fn (AppointmentMail $mail): bool => $mail->reason === 'reminder');
        Mail::assertQueuedCount(3);

        $this->post(route('booking.move', $appointment), ['slot' => '2027-01-12 11:00'])->assertForbidden();
        $this->get($signed('booking.manage'))->assertOk()->assertSee('Sposta a');
        $this->post($signed('booking.move'), ['slot' => '2027-01-13 09:00'])->assertOk();
        $this->assertSame(['2027-01-13 09:00', null], [$appointment->fresh()->starts_at->format('Y-m-d H:i'), $appointment->fresh()->reminder_sent_at]);

        $ics = CalendarFile::of($appointment->fresh()->load('type'));
        $this->assertStringContainsString('DTSTART:20270113T080000Z', $ics);

        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->post(route('appointments.move', $appointment), ['starts_at' => '2027-01-14T15:00'])->assertSessionHasNoErrors();
        $this->assertSame('15:00', $appointment->fresh()->starts_at->format('H:i'));
    }
}
