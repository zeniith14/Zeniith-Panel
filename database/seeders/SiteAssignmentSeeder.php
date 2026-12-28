<?php

namespace Database\Seeders;

use App\Models\CustomerSite;
use Modules\IspProvisioning\Models\ProvisioningStatusHistory;
use App\Models\SiteAssignment;
use App\Support\Plugins\PluginRepository;
use Illuminate\Database\Seeder;

class SiteAssignmentSeeder extends Seeder
{
    /**
     * Genera 1-2 servizi per ogni sede e ricostruisce uno storico di stato
     * plausibile, coerente con la state machine di provisioning definita
     * nel CLAUDE.md (pending -> validating -> provisioning -> active -> ...).
     */
    public function run(): void
    {
        CustomerSite::all()->each(function (CustomerSite $site) {
            $count = fake()->numberBetween(1, 2);

            SiteAssignment::factory()
                ->count($count)
                ->for($site, 'site')
                ->create()
                ->each(fn (SiteAssignment $assignment) => $this->seedHistoryFor($assignment));
        });
    }

    private function seedHistoryFor(SiteAssignment $assignment): void
    {
        if (! app(PluginRepository::class)->isEnabled('panel/isp-provisioning')) {
            return;
        }

        $order = ['pending', 'validating', 'provisioning', 'active'];
        $finalStatus = $assignment->status;

        $path = match ($finalStatus) {
            'suspended', 'released' => [...$order, $finalStatus],
            'error' => ['pending', 'validating', 'provisioning', 'error'],
            default => array_slice($order, 0, array_search($finalStatus, $order, true) + 1 ?: 1),
        };

        // Distanzia le transizioni negli ultimi ~90 giorni, in ordine cronologico.
        $changedAt = now()->subDays(fake()->numberBetween(30, 90));
        $previous = null;

        foreach ($path as $status) {
            $changedAt = $changedAt->copy()->addDays(fake()->numberBetween(1, 8));

            ProvisioningStatusHistory::create([
                'site_assignment_id' => $assignment->id,
                'from_status' => $previous,
                'to_status' => $status,
                'note' => $previous === null ? 'Richiesta attivazione servizio' : null,
                'changed_at' => $changedAt->isFuture() ? now() : $changedAt,
            ]);

            $previous = $status;
        }
    }
}
