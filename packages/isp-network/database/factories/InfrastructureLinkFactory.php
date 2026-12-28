<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\InfrastructureLink;
use Modules\IspNetwork\Models\InfrastructureNode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureLink>
 */
class InfrastructureLinkFactory extends Factory
{
    protected $model = InfrastructureLink::class;

    public function definition(): array
    {
        return [
            'source_node_id' => InfrastructureNode::factory(),
            'target_node_id' => InfrastructureNode::factory(),
            'link_type' => 'fiber',
            'status' => 'active',
        ];
    }
}
