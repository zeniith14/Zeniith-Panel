<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Appointments\Models\AppointmentType;

/** @extends Factory<AppointmentType> */
class AppointmentTypeFactory extends Factory
{
    protected $model = AppointmentType::class;

    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 100000);

        return [
            'name' => "Consulenza {$number}", 'slug' => "consulenza-{$number}", 'duration_minutes' => 60,
            'working_days' => [1, 2, 3, 4, 5], 'work_start' => '09:00', 'work_end' => '12:00',
            'min_notice_hours' => 12, 'max_days_ahead' => 30, 'is_public' => true, 'is_active' => true,
        ];
    }
}
