<?php

namespace Database\Factories;

use App\Enums\CatalogItemType;
use App\Models\CatalogItem;
use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogItem>
 */
class CatalogItemFactory extends Factory
{
    protected $model = CatalogItem::class;

    public function definition(): array
    {
        return [
            'type' => CatalogItemType::Product,
            'name' => fake()->words(3, true),
            'unit' => 'pz',
            'base_price' => '10',
            'tax_rate_id' => fn (): int => TaxRate::default()->id,
            'is_active' => true,
        ];
    }
}
