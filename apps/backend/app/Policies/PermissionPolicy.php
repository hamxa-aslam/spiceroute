<?php

namespace App\Policies;

use App\Models\User;
use App\Support\PermissionCatalog;

class PermissionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::ROLES_VIEW);
    }
}
