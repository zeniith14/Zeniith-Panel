<?php

namespace Database\Factories;

use App\Models\AssetProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetProfile>
 */
class AssetProfileFactory extends Factory
{
    protected $model = AssetProfile::class;

    /**
     * Catalogo di apparati tipici usati da un ISP FTTH/FWA.
     */
    public const CATALOG = [
        ['brand' => 'MikroTik', 'model' => 'hAP ac2', 'category' => 'router'],
        ['brand' => 'MikroTik', 'model' => 'RB750Gr3', 'category' => 'router'],
        ['brand' => 'Ubiquiti', 'model' => 'LiteBeam 5AC', 'category' => 'antenna'],
        ['brand' => 'Ubiquiti', 'model' => 'PowerBeam M5', 'category' => 'antenna'],
        ['brand' => 'Nokia', 'model' => 'G-140W-CT', 'category' => 'ont'],
        ['brand' => 'TP-Link', 'model' => 'CPE210', 'category' => 'antenna'],
        ['brand' => 'TP-Link', 'model' => 'TL-SG108', 'category' => 'switch'],
        ['brand' => 'Ubiquiti', 'model' => 'UniFi AP AC Lite', 'category' => 'access_point'],
    ];

    public function definition(): array
    {
        $entry = fake()->randomElement(self::CATALOG);

        return [
            ...$entry,
            'specs' => null,
        ];
    }
}
