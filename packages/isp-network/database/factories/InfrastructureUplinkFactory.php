<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureUplink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureUplink>
 */
class InfrastructureUplinkFactory extends Factory
{
    protected $model = InfrastructureUplink::class;

    public function definition(): array
    {
        return [
            'name' => 'UPL-'.fake()->unique()->numerify('####'),
            'source_pop_id' => InfrastructurePop::factory(),
            'provider' => fake()->company(),
            'capacity_mbps' => 1000,
            'medium' => 'fiber',
            'status' => 'active',
        ];
    }
}
