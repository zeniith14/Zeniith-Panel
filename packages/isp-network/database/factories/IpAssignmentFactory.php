<?php

namespace Database\Factories;

use App\Models\CustomerSite;
use Modules\IspNetwork\Models\IpAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpAssignment>
 */
class IpAssignmentFactory extends Factory
{
    protected $model = IpAssignment::class;

    public function definition(): array
    {
        $connectionType = fake()->randomElement(['pppoe', 'pppoe', 'static_ip', 'dhcp']);

        return [
            'customer_site_id' => CustomerSite::factory(),
            'ip_address_id' => null, // impostato esplicitamente dal seeder per gli static_ip
            'connection_type' => $connectionType,
            'pppoe_username' => $connectionType === 'pppoe'
                ? 'zn'.fake()->unique()->numerify('######')
                : null,
            'pppoe_password' => $connectionType === 'pppoe'
                ? fake()->regexify('[A-Za-z0-9]{10}')
                : null,
            'status' => fake()->randomElement(['active', 'active', 'active', 'suspended']),
            'assigned_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
        ];
    }
}
