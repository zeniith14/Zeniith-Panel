<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\NetworkKit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NetworkKit>
 */
class NetworkKitFactory extends Factory
{
    protected $model = NetworkKit::class;

    public function definition(): array
    {
        return [
            'provider' => fake()->company(),
            'code' => strtoupper(fake()->unique()->bothify('KIT-####')),
            'name' => fake()->words(2, true),
            'is_active' => true,
        ];
    }
}
