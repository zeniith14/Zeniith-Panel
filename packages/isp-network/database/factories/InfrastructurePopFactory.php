<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\InfrastructurePop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<InfrastructurePop>
 */
class InfrastructurePopFactory extends Factory
{
    protected $model = InfrastructurePop::class;

    public function definition(): array
    {
        $name = 'POP '.fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'province' => 'NA',
            'country' => 'Italia',
            'latitude' => null,
            'longitude' => null,
            'status' => 'active',
        ];
    }
}
