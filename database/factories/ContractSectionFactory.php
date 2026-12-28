<?php

namespace Database\Factories;

use App\Models\ContractSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContractSection>
 */
class ContractSectionFactory extends Factory
{
    protected $model = ContractSection::class;

    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(3, true),
            'slug' => fake()->unique()->slug(3),
            'body' => '<h2>'.fake()->sentence().'</h2><p>'.fake()->paragraph().'</p>',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
