<?php

namespace App\Policies;

use App\Models\CustomerFolderItem;
use App\Models\User;
use App\Support\FolderPermissionResolver;

class CustomerFolderItemPolicy
{
    public function __construct(private readonly FolderPermissionResolver $resolver) {}

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return $this->resolver->can($user, $customerFolderItem, 'view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function createWithin(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return $customerFolderItem->isFolder()
            && $this->resolver->can($user, $customerFolderItem, 'edit');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return ! $customerFolderItem->is_root
            && $this->resolver->can($user, $customerFolderItem, 'edit');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return ! $customerFolderItem->is_root
            && $this->resolver->can($user, $customerFolderItem, 'manage');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return ! $customerFolderItem->is_root
            && $this->resolver->can($user, $customerFolderItem, 'manage');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return ! $customerFolderItem->is_root
            && $this->resolver->can($user, $customerFolderItem, 'manage');
    }

    public function managePermissions(User $user, CustomerFolderItem $customerFolderItem): bool
    {
        return $this->resolver->can($user, $customerFolderItem, 'manage');
    }
}
