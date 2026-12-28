<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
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
            'title' => fake()->sentence(3),
            'type' => 'contract',
            'path' => 'contracts/test/'.fake()->uuid().'.pdf',
        ];
    }
}
