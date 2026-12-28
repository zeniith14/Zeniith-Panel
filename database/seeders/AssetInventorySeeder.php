<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetProfile;
use App\Models\CustomerSite;
use Database\Factories\AssetProfileFactory;
use Illuminate\Database\Seeder;

class AssetInventorySeeder extends Seeder
{
    public function run(): void
    {
        // Catalogo profili creato una sola volta (create diretta, non
        // factory, per evitare profili duplicati).
        $profiles = collect(AssetProfileFactory::CATALOG)
            ->map(fn (array $entry) => AssetProfile::create($entry));

        // ~7 apparati per profilo, per un magazzino di circa 55-60 unità.
        // ->for($profile) fissa l'FK a un profilo esistente, senza farne
        // generare uno nuovo per ogni asset (stesso principio già visto
        // per evitare i "record fantasma").
        $profiles->each(function (AssetProfile $profile) {
            Asset::factory()
                ->count(fake()->numberBetween(6, 9))
                ->for($profile, 'profile')
                ->create();
        });

        // Installa 1-2 apparati "deployed" su un sottoinsieme di sedi.
        $sites = CustomerSite::all()->random(min(25, CustomerSite::count()));
        $availableAssets = Asset::inRandomOrder()->get();
        $cursor = 0;

        foreach ($sites as $site) {
            $count = fake()->numberBetween(1, 2);

            for ($i = 0; $i < $count && $cursor < $availableAssets->count(); $i++) {
                $asset = $availableAssets[$cursor++];
                $asset->update(['status' => 'deployed']);

                AssetAssignment::create([
                    'asset_id' => $asset->id,
                    'customer_site_id' => $site->id,
                    'assigned_at' => fake()->dateTimeBetween('-1 year', '-1 week'),
                    'unassigned_at' => null,
                    'notes' => null,
                ]);
            }
        }

        // Il resto del magazzino resta con uno stato realistico misto.
        Asset::where('status', 'in_stock')
            ->inRandomOrder()
            ->limit(6)
            ->get()
            ->each(fn (Asset $asset) => $asset->update([
                'status' => fake()->randomElement(['maintenance', 'retired']),
            ]));
    }
}
