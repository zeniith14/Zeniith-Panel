<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Billing\Models\Invoice;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'number' => 'INT-'.fake()->unique()->numerify('#####'),
            'description' => fake()->randomElement(['Canone mensile', 'Installazione', 'Materiale di rete', 'Intervento tecnico']),
            'amount' => fake()->randomFloat(2, 50, 2000),
            'due_date' => fake()->dateTimeBetween('-1 month', '+1 month'),
            'status' => 'unpaid',
            'issued_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft', 'number' => null, 'issued_at' => null]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'paid',
            'paid_at' => now(),
        ]);
    }
}
