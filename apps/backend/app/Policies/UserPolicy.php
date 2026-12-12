<?php

namespace App\Policies;

use App\Models\User;
use App\Support\PermissionCatalog;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_VIEW);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_VIEW);
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_MANAGE);
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_MANAGE);
    }

    public function delete(User $actor, User $target): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_MANAGE)
            && ! $actor->is($target);
    }

    public function syncRoles(User $actor, User $target): bool
    {
        return $actor->hasPermission(PermissionCatalog::USERS_MANAGE);
    }
}
