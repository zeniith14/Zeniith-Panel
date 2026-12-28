<?php

namespace App\Support;

use App\Models\CustomerFolderItem;
use App\Models\User;

class FolderPermissionResolver
{
    private const RANK = ['none' => 0, 'view' => 1, 'edit' => 2, 'manage' => 3];

    /** @return 'none'|'view'|'edit'|'manage'|null */
    public function levelFor(User $user, CustomerFolderItem $item): ?string
    {
        if ($user->isRoot()) {
            return 'manage';
        }

        $roleIds = $user->roles()->pluck('roles.id');
        $node = $item;
        $visited = [];

        while ($node !== null && ! isset($visited[$node->id])) {
            $visited[$node->id] = true;
            $directUserLevel = $node->permissions()
                ->where('grantee_type', 'user')
                ->where('grantee_id', $user->id)
                ->value('level');

            if (is_string($directUserLevel)) {
                return $directUserLevel;
            }

            $roleLevel = $node->permissions()
                ->where('grantee_type', 'role')
                ->whereIn('grantee_id', $roleIds)
                ->pluck('level')
                ->sortByDesc(fn (string $level): int => self::RANK[$level] ?? -1)
                ->first();

            if (is_string($roleLevel)) {
                return $roleLevel;
            }

            $node = $node->parent;
        }

        return null;
    }

    public function can(User $user, CustomerFolderItem $item, string $atLeast): bool
    {
        $level = $this->levelFor($user, $item);

        return $level !== null
            && isset(self::RANK[$level], self::RANK[$atLeast])
            && self::RANK[$level] >= self::RANK[$atLeast];
    }
}
