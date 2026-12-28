<?php

namespace Database\Factories;

use Modules\IspProvisioning\Models\ProvisioningStatusHistory;
use App\Models\SiteAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProvisioningStatusHistory>
 *
 * Nota: per costruire uno storico coerente con la state machine (pending ->
 * validating -> provisioning -> active -> ...) si usa il seeder dedicato
 * (SiteAssignmentSeeder), non le transizioni casuali di questa factory.
 */
class ProvisioningStatusHistoryFactory extends Factory
{
    protected $model = ProvisioningStatusHistory::class;

    public function definition(): array
    {
        return [
            'site_assignment_id' => SiteAssignment::factory(),
            'from_status' => null,
            'to_status' => 'pending',
            'note' => null,
            'changed_at' => fake()->dateTimeBetween('-1 year', 'now'),
        ];
    }
}
