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
            'document_type' => Invoice::TYPE_INVOICE,
            'number' => 'INT-'.fake()->unique()->numerify('#####'),
            'description' => fake()->randomElement(['Canone mensile', 'Installazione', 'Materiale di rete', 'Intervento tecnico']),
            'amount' => fake()->randomFloat(2, 50, 2000),
            'due_date' => fake()->dateTimeBetween('-1 month', '+1 month'),
            'payment_method_code' => 'MP05',
            'status' => 'unpaid',
            'issued_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft', 'number' => null, 'issued_at' => null]);
    }

    public function creditNote(?Invoice $original = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'document_type' => Invoice::TYPE_CREDIT_NOTE,
            'credit_for_invoice_id' => $original?->id,
            'customer_id' => $original?->customer_id ?? $attributes['customer_id'],
            'amount' => -abs((float) ($attributes['amount'] ?? 100)),
            'description' => $original ? "Storno fattura {$original->number}" : 'Nota di credito',
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'paid',
            'paid_at' => now(),
        ]);
    }
}
