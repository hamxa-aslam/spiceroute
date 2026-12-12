<?php

namespace App\Policies;

use App\Models\User;
use App\Support\PermissionCatalog;

class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission(PermissionCatalog::AUDIT_VIEW);
    }
}
