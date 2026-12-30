<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Appointments\Models\AppointmentType;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\LeaveRequest;
use Modules\Hr\Models\LeaveType;
use Modules\Planning\Mail\WeekShiftsMail;
use Modules\Planning\Models\Shift;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_shifts_are_assigned_copied_and_compared_with_commitments(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $person = User::factory()->create(['name' => 'Carla Prova']);
        $data = ['user_id' => $person->id, 'dates' => ['2027-01-11', '2027-01-12'], 'from' => '09:00', 'to' => '13:00'];

        $this->post(route('planning.shifts.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('planning.shifts.store'), [...$data, 'dates' => ['2027-01-13', '2027-01-12'], 'from' => '12:00', 'to' => '14:00'])->assertSessionHasErrors('dates');
        $this->assertSame(2, Shift::query()->count());

        AppointmentType::factory()->create(['name' => 'Sopralluogo'])->appointments()->create([
            'user_id' => $person->id, 'contact_name' => 'Dario Prova', 'starts_at' => '2027-01-11 10:00', 'ends_at' => '2027-01-11 11:00',
        ]);
        $this->get(route('planning.index', ['week' => '2027-01-11']))->assertOk()->assertSee('Sopralluogo: Dario Prova')->assertSee('1 h impegnate su 8');

        $this->post(route('planning.copy', ['week' => '2027-01-18']))->assertSessionHas('status', 'Turni copiati: 2.');
        $this->post(route('planning.copy', ['week' => '2027-01-18']))->assertSessionHas('status', 'Niente da copiare.');
    }

    public function test_a_technician_sees_only_their_own_week_and_cannot_assign(): void
    {
        $other = User::factory()->create(['name' => 'Elena Prova']);
        $shift = Shift::query()->create(['user_id' => $other->id, 'starts_at' => '2027-01-11 09:00', 'ends_at' => '2027-01-11 10:00']);
        Permission::findOrCreate('planning.view', 'web');
        $this->actingAs(tap(User::factory()->create())->givePermissionTo('planning.view'));

        $this->get(route('planning.index', ['week' => '2027-01-11']))->assertOk()->assertDontSee('Elena Prova');
        $this->delete(route('planning.shifts.destroy', $shift))->assertForbidden();
        $this->post(route('planning.shifts.store'), [])->assertForbidden();
    }

    public function test_leave_shows_up_and_takes_the_person_out_of_who_is_free(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create(['role' => 'root']));
        $person = User::factory()->create(['name' => 'Fabio Prova']);
        $this->post(route('planning.shifts.store'), ['user_id' => $person->id, 'dates' => ['2027-01-11', '2027-01-12'], 'from' => '09:00', 'to' => '18:00'])->assertSessionHasNoErrors();

        $employee = Employee::query()->create(['code' => 'DIP-PROVA', 'user_id' => $person->id, 'first_name' => 'Fabio', 'last_name' => 'Prova', 'status' => 'active']);
        $type = LeaveType::query()->firstOrCreate(['code' => 'ferie'], ['name' => 'Ferie', 'unit' => 'days']);
        LeaveRequest::query()->create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => '2027-01-11', 'end_date' => '2027-01-11', 'quantity' => '1', 'status' => 'approved']);

        $search = fn (string $day) => $this->get(route('planning.index', ['week' => '2027-01-11', 'free_on' => $day, 'free_from' => '10:00', 'free_to' => '11:00']))->assertOk();
        $search('2027-01-11')->assertSee('Assente')->assertSee('Nessuno di turno e libero');
        $search('2027-01-12')->assertSee('Liberi: Fabio Prova');

        $this->post(route('planning.notify', ['week' => '2027-01-11']))->assertSessionHas('status', 'Turni inviati a 1 persone.');
        Mail::assertSent(WeekShiftsMail::class, fn (WeekShiftsMail $mail): bool => $mail->hasTo($person->email) && str_contains($mail->render(), '09:00-18:00'));
    }
}
