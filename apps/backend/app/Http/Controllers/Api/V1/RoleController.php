<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\SyncRolePermissionsRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->with('permissions')
            ->withCount('users')
            ->orderBy('id')
            ->get();

        return RoleResource::collection($roles);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $this->authorize('create', Role::class);

        $role = Role::create([
            'name' => $request->string('name'),
            'slug' => $this->uniqueSlug($request->string('name')->value()),
            'description' => $request->input('description'),
            'is_system' => false,
        ]);

        if ($request->has('permission_ids')) {
            $role->permissions()->sync($request->input('permission_ids', []));
        }

        $role->load('permissions');

        AuditLogger::log('role.created', $role, null, [
            'name' => $role->name,
            'slug' => $role->slug,
            'permissions' => $role->permissions->pluck('name')->values()->all(),
        ]);

        return (new RoleResource($role))->response()->setStatusCode(201);
    }

    public function update(UpdateRoleRequest $request, Role $role): RoleResource
    {
        $this->authorize('update', $role);

        if ($role->is_system && $request->filled('name') && $request->string('name')->value() !== $role->name) {
            throw ValidationException::withMessages([
                'name' => ['System role names cannot be changed.'],
            ]);
        }

        $before = [
            'name' => $role->name,
            'description' => $role->description,
        ];

        $role->update($request->safe()->only(['name', 'description']));
        $role->load('permissions');

        AuditLogger::log('role.updated', $role, $before, [
            'name' => $role->name,
            'description' => $role->description,
        ]);

        return new RoleResource($role);
    }

    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role): RoleResource
    {
        $this->authorize('syncPermissions', $role);

        if ($role->isOwner()) {
            abort(403, 'Owner permissions cannot be restricted.');
        }

        $before = $role->permissions()->pluck('name')->values()->all();
        $role->permissions()->sync($request->input('permission_ids', []));
        $role->load('permissions');

        AuditLogger::log('role.permissions.updated', $role, ['permissions' => $before], [
            'permissions' => $role->permissions->pluck('name')->values()->all(),
        ]);

        return new RoleResource($role);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('delete', $role);

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => ['A role assigned to users cannot be deleted. Reassign those users first.'],
            ]);
        }

        AuditLogger::log('role.deleted', $role, [
            'name' => $role->name,
            'slug' => $role->slug,
            'permissions' => $role->permissions()->pluck('name')->values()->all(),
        ]);

        $role->delete();

        return response()->json(['message' => 'Role deleted.']);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        $suffix = 2;

        while (Role::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
