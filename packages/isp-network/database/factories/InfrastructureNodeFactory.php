<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InfrastructureNode>
 */
class InfrastructureNodeFactory extends Factory
{
    protected $model = InfrastructureNode::class;

    public function definition(): array
    {
        $name = 'Apparato '.fake()->unique()->bothify('??-####');

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'node_type' => 'router',
            'infra_pop_id' => InfrastructurePop::factory(),
            'status' => 'active',
        ];
    }
}
