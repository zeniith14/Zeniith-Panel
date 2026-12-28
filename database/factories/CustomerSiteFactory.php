<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerSite>
 */
class CustomerSiteFactory extends Factory
{
    protected $model = CustomerSite::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'parent_id' => null,
            'site_type' => 'operational',
            'danea_site_key' => null,
            'danea_destination_id' => null,
            'danea_data' => null,
            'name' => fake()->randomElement(['Sede legale', 'Sede operativa', 'Magazzino', 'Ufficio', 'Filiale']),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'province' => strtoupper(fake()->lexify('??')),
            'postal_code' => fake()->numerify('#####'),
            'status' => fake()->randomElement([
                'active', 'active', 'active', 'provisioning', 'pending', 'suspended', 'error',
            ]),
            'bandwidth_down_mbps' => fake()->randomElement([50, 100, 200, 300, 500, 1000]),
            'bandwidth_up_mbps' => fake()->randomElement([10, 20, 30, 50, 100, 200]),
        ];
    }
}
