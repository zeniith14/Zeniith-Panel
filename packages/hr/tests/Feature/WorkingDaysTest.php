<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Hr\Models\Employee;
use Modules\Hr\Models\LeaveRequest;
use Modules\Hr\Models\LeaveType;
use Modules\Hr\Support\HrDefaults;
use Modules\Hr\Support\WorkingDays;
use Tests\TestCase;

class WorkingDaysTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekends_and_italian_holidays_are_not_counted(): void
    {
        // Pasquetta 6 aprile 2026; 25 aprile è di sabato
        $this->assertSame(4, WorkingDays::between(Carbon::parse('2026-04-06'), Carbon::parse('2026-04-10')));
        // 8 dicembre
        $this->assertSame(4, WorkingDays::between(Carbon::parse('2026-12-07'), Carbon::parse('2026-12-13')));
        // 4 ottobre festivo dal 2026 (nel 2027 è lunedì)
        $this->assertTrue(WorkingDays::isHoliday(Carbon::parse('2027-10-04')));
        $this->assertFalse(WorkingDays::isHoliday(Carbon::parse('2025-10-04')));
    }

    public function test_leave_days_are_counted_when_the_quantity_is_left_empty(): void
    {
        HrDefaults::ensureSeeded();
        $this->travelTo('2026-03-01 09:00');
        $user = User::factory()->create();
        $user->givePermissionTo('hr.self');
        $employee = Employee::query()->create([
            'code' => 'DIP-00001', 'user_id' => $user->id, 'first_name' => 'Elena', 'last_name' => 'Prova',
            'contract_type' => 'permanent', 'weekly_hours' => 40, 'annual_leave_days' => 26, 'annual_rol_hours' => 32, 'status' => 'active',
        ]);
        $holidays = LeaveType::query()->where('code', 'ferie')->sole();
        $hours = LeaveType::query()->where('code', 'rol')->sole();

        $this->actingAs($user)->post(route('hr.leaves.store'), [
            'leave_type_id' => $holidays->id, 'start_date' => '2026-04-03', 'end_date' => '2026-04-10',
        ])->assertSessionHasNoErrors();
        $this->assertSame(5.0, (float) LeaveRequest::query()->sole()->quantity);

        $this->post(route('hr.leaves.store'), [
            'leave_type_id' => $hours->id, 'start_date' => '2026-05-04', 'end_date' => '2026-05-04',
        ])->assertSessionHasErrors('quantity');

        $this->post(route('hr.leaves.store'), [
            'leave_type_id' => $holidays->id, 'start_date' => '2026-05-09', 'end_date' => '2026-05-10',
        ])->assertSessionHasErrors('start_date');
        $this->assertSame(1, $employee->leaveRequests()->count());
    }
}
