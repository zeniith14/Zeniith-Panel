<?php

namespace Database\Factories;

use App\Models\CustomerFolderItem;
use App\Models\CustomerFolderPermission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerFolderPermission>
 */
class CustomerFolderPermissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folder_item_id' => CustomerFolderItem::factory(),
            'grantee_type' => 'user',
            'grantee_id' => User::factory(),
            'level' => 'view',
            'granted_by' => User::factory(),
        ];
    }
}
