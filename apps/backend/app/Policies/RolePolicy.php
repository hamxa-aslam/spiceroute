<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_VIEW);
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_VIEW);
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_MANAGE);
    }

    public function update(User $actor, Role $role): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_MANAGE) && ! $role->isOwner();
    }

    public function delete(User $actor, Role $role): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_MANAGE)
            && ! $role->is_system
            && ! $role->isOwner();
    }

    public function syncPermissions(User $actor, Role $role): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_MANAGE) && ! $role->isOwner();
    }
}
