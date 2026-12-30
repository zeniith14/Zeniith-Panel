<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Attendance\Models\Attendance;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_clocking_in_and_out_corrections_and_monthly_export(): void
    {
        config(['app.display_timezone' => 'Europe/Rome']);
        $worker = User::factory()->create(['name' => 'Elena Prova']);
        $worker->givePermissionTo('attendance.use');
        $this->travelTo('2026-06-10 06:00 UTC');
        $this->actingAs($worker)->post(route('attendance.toggle'));
        $this->travelTo('2026-06-10 10:30 UTC');
        $this->post(route('attendance.toggle'));

        $row = Attendance::query()->sole();
        $this->assertSame(270, $row->minutes());
        $this->get(route('attendance.index'))->assertOk()->assertSee('4 h 30 min');
        $this->get(route('attendance.export'))->assertForbidden();
        $this->put(route('attendance.update', $row), ['check_in' => '2026-06-10T08:00', 'check_out' => '2026-06-10T18:00'])->assertForbidden();

        $boss = User::factory()->create(['role' => 'root']);
        $this->actingAs($boss)->put(route('attendance.update', $row), ['check_in' => '2026-06-10T08:00', 'check_out' => '2026-06-10T07:00'])->assertSessionHasErrors('check_out');
        $this->put(route('attendance.update', $row), ['check_in' => '2026-06-10T08:00', 'check_out' => '2026-06-10T17:00'])->assertSessionHasNoErrors();
        $this->assertSame('06:00', $row->fresh()->check_in->format('H:i'));

        $csv = $this->get(route('attendance.export', ['month' => '2026-06']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Elena Prova";2026-06-10;9,00', $csv);
        $payroll = $this->get(route('attendance.payroll', ['month' => '2026-06']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Elena Prova";1;9,00;0;', $payroll);
    }
}
