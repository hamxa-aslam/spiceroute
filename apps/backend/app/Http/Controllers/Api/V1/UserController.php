<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\SyncUserRolesRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $users = User::query()
            ->with('roles')
            ->when($request->string('search')->trim()->value(), function ($query, string $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(20);

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $roleIds = $request->input('role_ids', []);
        $this->guardOwnerAssignment($request->user(), $roleIds);

        $user = User::create([
            'name' => $request->string('name'),
            'email' => $request->string('email'),
            'password' => Hash::make($request->string('password')),
        ]);

        if ($roleIds !== []) {
            $user->roles()->sync($roleIds);
        }

        $user->load('roles');

        AuditLogger::log('user.created', $user, null, [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('slug')->values()->all(),
        ]);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $this->authorize('update', $user);

        if ($user->isOwner() && ! $request->user()->isOwner()) {
            abort(403, 'Only an Owner may modify an Owner account.');
        }

        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
        ];

        $data = $request->safe()->only(['name', 'email']);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->string('password'));
        }

        $user->update($data);
        $user->load('roles');

        AuditLogger::log('user.updated', $user, $oldValues, [
            'name' => $user->name,
            'email' => $user->email,
            'password_changed' => $request->filled('password'),
        ]);

        return new UserResource($user);
    }

    public function syncRoles(SyncUserRolesRequest $request, User $user): UserResource
    {
        $this->authorize('syncRoles', $user);

        $actor = $request->user();
        $roleIds = array_map('intval', $request->input('role_ids', []));

        if ($user->isOwner() && ! $actor->isOwner()) {
            abort(403, 'Only an Owner may change an Owner account.');
        }

        $this->guardOwnerAssignment($actor, $roleIds);

        $ownerRoleId = Role::query()->where('slug', Role::OWNER)->value('id');

        if ($user->isOwner() && ! in_array($ownerRoleId, $roleIds, true)) {
            $this->guardLastOwner($user);
        }

        $before = $user->roles()->pluck('slug')->values()->all();
        $user->roles()->sync($roleIds);
        $user->load('roles');

        AuditLogger::log('user.roles.updated', $user, ['roles' => $before], [
            'roles' => $user->roles->pluck('slug')->values()->all(),
        ]);

        return new UserResource($user);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        if ($user->isOwner() && ! $request->user()->isOwner()) {
            abort(403, 'Only an Owner may delete an Owner account.');
        }

        if ($user->isOwner()) {
            $this->guardLastOwner($user);
        }

        AuditLogger::log('user.deleted', $user, [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles()->pluck('slug')->values()->all(),
        ]);

        $user->delete();

        return response()->json(['message' => 'User deleted.']);
    }

    /**
     * Only an Owner may grant the Owner role.
     *
     * @param  array<int, int|string>  $roleIds
     */
    private function guardOwnerAssignment(User $actor, array $roleIds): void
    {
        $ownerRoleId = Role::query()->where('slug', Role::OWNER)->value('id');

        if ($ownerRoleId && in_array((int) $ownerRoleId, array_map('intval', $roleIds), true) && ! $actor->isOwner()) {
            abort(403, 'Only an Owner may assign the Owner role.');
        }
    }

    private function guardLastOwner(User $user): void
    {
        $ownerCount = User::query()
            ->whereHas('roles', fn ($query) => $query->where('slug', Role::OWNER))
            ->count();

        if ($ownerCount <= 1) {
            throw ValidationException::withMessages([
                'roles' => ['The last Owner cannot be removed. Assign another Owner first.'],
            ]);
        }
    }
}
