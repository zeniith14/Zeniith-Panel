<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\DaneaSync\Models\DaneaSyncRun;

/**
 * @extends Factory<DaneaSyncRun>
 */
class DaneaSyncRunFactory extends Factory
{
    protected $model = DaneaSyncRun::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => 'completed',
            'source_checksum' => fake()->sha256(),
            'received_count' => 10,
            'created_count' => 8,
            'updated_count' => 2,
            'excluded_count' => 1,
            'archived_count' => 0,
            'completed_at' => now(),
        ];
    }
}
