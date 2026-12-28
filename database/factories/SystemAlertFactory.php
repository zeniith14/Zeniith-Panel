<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\SystemAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SystemAlert>
 */
class SystemAlertFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'severity' => 'warning',
            'title' => fake()->sentence(4),
            'message' => fake()->sentence(),
            'status' => 'open',
            'detected_at' => now(),
        ];
    }
}
