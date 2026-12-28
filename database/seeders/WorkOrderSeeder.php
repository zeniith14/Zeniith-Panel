<?php

namespace Database\Seeders;

use App\Models\CustomerSite;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;

class WorkOrderSeeder extends Seeder
{
    /**
     * Genera ordini di lavoro sparsi nel mese corrente, su un sottoinsieme
     * casuale di sedi (non tutte, per un calendario realistico).
     */
    public function run(): void
    {
        $sites = CustomerSite::all()->random(min(20, CustomerSite::count()));

        foreach ($sites as $site) {
            WorkOrder::factory()
                ->count(fake()->numberBetween(1, 3))
                ->for($site, 'site')
                ->create();
        }
    }
}
