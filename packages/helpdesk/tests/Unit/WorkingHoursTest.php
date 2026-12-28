<?php

namespace Modules\Helpdesk\Tests\Unit;

use Carbon\CarbonImmutable;
use Modules\Helpdesk\Support\WorkingHours;
use PHPUnit\Framework\TestCase;

class WorkingHoursTest extends TestCase
{
    private WorkingHours $hours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hours = new WorkingHours([1, 2, 3, 4, 5], '09:00', '18:00', 'Europe/Rome');
    }

    public function test_time_left_on_friday_continues_on_monday(): void
    {
        $this->assertDue('2027-01-11 12:00', '2027-01-08 17:00', 240);
    }

    public function test_time_before_opening_and_on_weekends_does_not_count(): void
    {
        $this->assertDue('2027-01-08 10:00', '2027-01-08 06:30', 60);
        $this->assertDue('2027-01-11 10:00', '2027-01-09 12:00', 60);
    }

    public function test_a_target_can_fall_exactly_at_closing_time(): void
    {
        $this->assertDue('2027-01-08 18:00', '2027-01-08 09:00', 540);
    }

    public function test_opening_hours_stay_local_when_the_clock_changes(): void
    {
        // Ora legale nella notte tra sabato 27 e domenica 28 marzo 2027.
        $this->assertDue('2027-03-29 10:00', '2027-03-26 17:00', 120);
    }

    public function test_minutes_between_is_the_inverse_of_add(): void
    {
        $from = $this->at('2027-01-08 17:15');

        $this->assertSame(1000, $this->hours->minutesBetween($from, $this->hours->add($from, 1000)));
        $this->assertSame(0, $this->hours->minutesBetween($this->at('2027-01-09 10:00'), $this->at('2027-01-10 10:00')));
    }

    private function assertDue(string $expected, string $from, int $minutes): void
    {
        $this->assertSame($expected, $this->hours->add($this->at($from), $minutes)->setTimezone('Europe/Rome')->format('Y-m-d H:i'));
    }

    private function at(string $local): CarbonImmutable
    {
        return CarbonImmutable::parse($local, 'Europe/Rome');
    }
}
