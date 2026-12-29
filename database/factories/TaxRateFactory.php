<?php

namespace Database\Factories;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxRate>
 */
class TaxRateFactory extends Factory
{
    protected $model = TaxRate::class;

    public function definition(): array
    {
        return ['name' => 'IVA 22%', 'rate' => 22, 'natura' => null, 'esigibilita' => 'I', 'is_default' => false, 'is_active' => true];
    }
}
