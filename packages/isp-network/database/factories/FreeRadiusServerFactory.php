<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\FreeRadiusServer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FreeRadiusServer>
 */
class FreeRadiusServerFactory extends Factory
{
    protected $model = FreeRadiusServer::class;

    public function definition(): array
    {
        return [
            'name' => 'Radius '.fake()->unique()->city(),
            'enabled' => fake()->boolean(80),
            'host' => fake()->domainName(),
            'port' => 3306,
            'database' => 'radius',
            'username' => 'radius_ro',
            'password' => fake()->password(),
        ];
    }
}
