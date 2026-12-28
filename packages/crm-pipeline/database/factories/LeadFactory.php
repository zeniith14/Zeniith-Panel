<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CrmPipeline\Models\Lead;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'company_name' => fake()->company(),
            'contact_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'source' => fake()->randomElement(['Passaparola', 'Sito web', 'Fiera', 'Chiamata a freddo']),
            'stage' => 'new',
            'stage_changed_at' => now(),
            'estimated_value' => fake()->randomFloat(2, 300, 15000),
            'expected_close_date' => fake()->dateTimeBetween('now', '+3 months'),
        ];
    }

    public function stage(string $stage): static
    {
        return $this->state(fn (array $attributes): array => ['stage' => $stage, 'stage_changed_at' => now()]);
    }
}
