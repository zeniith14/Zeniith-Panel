<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\CustomerSite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetAssignment>
 */
class AssetAssignmentFactory extends Factory
{
    protected $model = AssetAssignment::class;

    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'customer_site_id' => CustomerSite::factory(),
            'assigned_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
            'unassigned_at' => null,
            'notes' => null,
        ];
    }
}
