<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    protected $model = Asset::class;

    public function definition(): array
    {
        return [
            'asset_profile_id' => AssetProfile::factory(),
            'serial_number' => strtoupper(fake()->unique()->bothify('SN-????-########')),
            'mac_address' => fake()->macAddress(),
            'status' => 'in_stock',
            'purchased_at' => fake()->dateTimeBetween('-2 years', '-1 month'),
            'notes' => null,
        ];
    }
}
