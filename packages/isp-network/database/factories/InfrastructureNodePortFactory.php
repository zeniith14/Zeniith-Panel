<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructureNodePort;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureNodePort>
 */
class InfrastructureNodePortFactory extends Factory
{
    protected $model = InfrastructureNodePort::class;

    public function definition(): array
    {
        return [
            'infra_node_id' => InfrastructureNode::factory(),
            'name' => 'eth'.fake()->unique()->numberBetween(1, 999999),
            'port_type' => 'sfp_plus',
            'status' => 'available',
            'speed' => '10 Gbps',
        ];
    }
}
