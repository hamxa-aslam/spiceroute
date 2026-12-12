<?php

namespace App\Models;

use App\Support\PermissionCatalog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): MorphToMany
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles', 'model_id', 'role_id');
    }

    public function hasRole(string $slug): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('slug', $slug);
        }

        return $this->roles()->where('slug', $slug)->exists();
    }

    public function isOwner(): bool
    {
        return $this->hasRole(Role::OWNER);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isOwner()) {
            return true;
        }

        $roleQuery = $this->roles();

        return $roleQuery->whereHas('permissions', function ($query) use ($permission): void {
            $query->where('name', $permission);
        })->exists();
    }

    /**
     * @return array<int, string>
     */
    public function permissionNames(): array
    {
        if ($this->isOwner()) {
            return PermissionCatalog::names();
        }

        return Permission::query()
            ->whereHas('roles', function ($query): void {
                $query->whereIn('roles.id', $this->roles()->select('roles.id'));
            })
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    public function assignRole(Role|string $role): void
    {
        $roleId = $role instanceof Role ? $role->id : Role::query()->where('slug', $role)->value('id');

        if ($roleId) {
            $this->roles()->syncWithoutDetaching([$roleId]);
        }
    }

    /**
     * @param  array<int, int|string>  $roles
     */
    public function syncRoles(array $roles): void
    {
        $ids = collect($roles)->map(function ($role) {
            if ($role instanceof Role) {
                return $role->id;
            }
            if (is_numeric($role)) {
                return (int) $role;
            }

            return Role::query()->where('slug', $role)->value('id');
        })->filter()->unique()->values()->all();

        $this->roles()->sync($ids);
    }
}
