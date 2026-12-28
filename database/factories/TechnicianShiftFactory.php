<?php

namespace Database\Factories;

use App\Models\TechnicianShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TechnicianShift>
 */
class TechnicianShiftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'started_at' => now(),
            'signature' => 'data:image/png;base64,test',
            'presence_photo_path' => 'technician-shifts/test.jpg',
        ];
    }
}
