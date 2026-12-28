<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\DaneaSync\Models\DaneaSyncCommand;

/**
 * @extends Factory<DaneaSyncCommand>
 */
class DaneaSyncCommandFactory extends Factory
{
    protected $model = DaneaSyncCommand::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requested_by' => User::factory(),
            'status' => 'pending',
            'requested_at' => now(),
        ];
    }
}
