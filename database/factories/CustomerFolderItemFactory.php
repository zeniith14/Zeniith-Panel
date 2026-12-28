<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerFolderItem>
 */
class CustomerFolderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'parent_id' => null,
            'type' => 'folder',
            'name' => $name = fake()->unique()->words(2, true),
            'normalized_name' => mb_strtolower($name),
            'active_name' => mb_strtolower($name),
            'is_root' => false,
            'root_marker' => null,
            'created_by' => User::factory(),
        ];
    }

    public function root(): static
    {
        return $this->state(fn (): array => [
            'parent_id' => null,
            'name' => 'Cartelle',
            'normalized_name' => null,
            'active_name' => null,
            'is_root' => true,
            'root_marker' => true,
        ]);
    }

    public function file(): static
    {
        return $this->state(fn (): array => [
            'type' => 'file',
            'disk_filename' => fake()->uuid(),
            'mime_type' => 'text/plain',
            'size_bytes' => 100,
            'original_extension' => 'txt',
        ]);
    }
}
