<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Purchasing\Models\Supplier;

/** @extends Factory<Supplier> */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return ['name' => 'Fornitore '.fake()->unique()->numberBetween(1, 100000)];
    }
}
