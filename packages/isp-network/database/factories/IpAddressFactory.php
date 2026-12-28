<?php

namespace Database\Factories;

use Modules\IspNetwork\Models\IpAddress;
use Modules\IspNetwork\Models\IpSubnet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpAddress>
 */
class IpAddressFactory extends Factory
{
    protected $model = IpAddress::class;

    public function definition(): array
    {
        return [
            'ip_subnet_id' => IpSubnet::factory(),
            'address' => fake()->unique()->ipv4(),
            'type' => 'customer',
            'status' => 'free',
        ];
    }
}
