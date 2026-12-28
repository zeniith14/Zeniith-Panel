<?php

namespace Database\Factories;

use App\Models\Customer;
use Modules\DaneaSync\Models\DaneaCustomerContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DaneaCustomerContact>
 */
class DaneaCustomerContactFactory extends Factory
{
    protected $model = DaneaCustomerContact::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'danea_contact_key' => fake()->unique()->sha256(),
            'name' => fake()->name(),
            'is_admin_reference' => false,
            'phone' => fake()->phoneNumber(),
            'mobile' => fake()->phoneNumber(),
            'fax' => null,
            'email' => fake()->safeEmail(),
            'pec' => null,
            'notes' => null,
            'danea_data' => [],
            'source_synced_at' => now(),
        ];
    }
}
