<?php

namespace Database\Factories;

use App\Models\ServicePlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServicePlan>
 */
class ServicePlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'FTTH '.fake()->randomElement([100, 300, 1000]).' Mbps',
            'service_type' => 'FTTH',
            'bandwidth_down_mbps' => fake()->randomElement([100, 300, 1000]),
            'bandwidth_up_mbps' => fake()->randomElement([20, 50, 100]),
            'monthly_price' => fake()->randomFloat(2, 20, 100),
            'provisioning_profile' => [],
            'is_active' => true,
        ];
    }
}
