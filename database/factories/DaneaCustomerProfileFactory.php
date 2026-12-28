<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\DaneaSync\Models\DaneaCustomerProfile;

/**
 * @extends Factory<DaneaCustomerProfile>
 */
class DaneaCustomerProfileFactory extends Factory
{
    protected $model = DaneaCustomerProfile::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'danea_internal_id' => fake()->unique()->numberBetween(1, 999999),
            'danea_code' => fake()->unique()->numerify('#####'),
            'name' => fake()->company(),
            'email' => fake()->safeEmail(),
            'is_customer' => true,
            'is_supplier' => false,
            'extra1' => fake()->randomElement(['ZENIITH', null]),
            'source_synced_at' => now(),
        ];
    }
}
