<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        $isCompany = fake()->boolean(70);

        return [
            'name' => $isCompany
                ? fake()->company().' '.fake()->randomElement(['Srl', 'Spa', 'Snc', 'Sas'])
                : fake()->name(),
            'vat_number' => $isCompany
                ? fake()->numerify('IT###########')
                : strtoupper(fake()->bothify('??????##?##?###?')),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('3## #######'),
            'danea_code' => 'DN-'.fake()->unique()->numerify('#####'),
            'status' => fake()->randomElement(['active', 'active', 'active', 'suspended', 'archived']),
        ];
    }
}
