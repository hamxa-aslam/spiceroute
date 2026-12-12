<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class RbacApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
    }

    public function test_owner_can_list_users_with_roles_and_permissions(): void
    {
        $owner = $this->userWithRole(Role::OWNER);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('data.0.is_owner', true)
            ->assertJsonPath('data.0.roles.0.slug', Role::OWNER)
            ->assertJsonFragment(['permissions' => PermissionCatalog::names()]);
    }

    public function test_administrator_can_view_users_but_cannot_manage_them_by_default(): void
    {
        $admin = $this->userWithRole(Role::ADMINISTRATOR);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/users')->assertOk();
        $this->getJson('/api/v1/roles')->assertOk();

        $this->postJson('/api/v1/users', [
            'name' => 'New User',
            'email' => 'new@spiceroute.dev',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ])->assertForbidden();

        $this->getJson('/api/v1/audit-logs')->assertForbidden();

        $accountantRole = Role::query()->where('slug', Role::ACCOUNTANT)->firstOrFail();
        $this->putJson("/api/v1/roles/{$accountantRole->id}/permissions", [
            'permission_ids' => [],
        ])->assertForbidden();
    }

    public function test_warehouse_manager_has_inventory_access_but_not_finance_or_governance(): void
    {
        $manager = $this->userWithRole(Role::WAREHOUSE_MANAGER);

        $this->assertTrue($manager->hasPermission('inventory.adjust'));
        $this->assertFalse($manager->hasPermission('finance.view'));
        $this->assertFalse($manager->hasPermission('users.view'));

        Sanctum::actingAs($manager);

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/audit-logs')->assertForbidden();
    }

    public function test_accountant_has_finance_access_but_not_user_governance(): void
    {
        $accountant = $this->userWithRole(Role::ACCOUNTANT);

        $this->assertTrue($accountant->hasPermission('accounting.post'));
        $this->assertFalse($accountant->hasPermission('users.manage'));

        Sanctum::actingAs($accountant);

        $this->getJson('/api/v1/roles')->assertForbidden();
        $this->getJson('/api/v1/permissions')->assertForbidden();
    }

    public function test_salesman_is_restricted_from_governance_and_finance(): void
    {
        $salesman = $this->userWithRole(Role::SALESMAN);

        $this->assertTrue($salesman->hasPermission('sales.create'));
        $this->assertFalse($salesman->hasPermission('finance.view'));
        $this->assertFalse($salesman->hasPermission('users.view'));

        Sanctum::actingAs($salesman);

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->getJson('/api/v1/audit-logs')->assertForbidden();
    }

    public function test_owner_can_create_user_assign_roles_and_audit_the_change(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $warehouseRole = Role::query()->where('slug', Role::WAREHOUSE_MANAGER)->firstOrFail();

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Warehouse Lead',
            'email' => 'warehouse@spiceroute.dev',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'role_ids' => [$warehouseRole->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'warehouse@spiceroute.dev')
            ->assertJsonPath('data.roles.0.slug', Role::WAREHOUSE_MANAGER);

        $this->assertDatabaseHas('users', ['email' => 'warehouse@spiceroute.dev']);
        $this->assertDatabaseHas('model_has_roles', [
            'role_id' => $warehouseRole->id,
            'model_type' => User::class,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);
    }

    public function test_owner_can_update_role_permissions_and_the_change_is_enforced_and_audited(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $adminRole = Role::query()->where('slug', Role::ADMINISTRATOR)->firstOrFail();
        $usersView = Permission::query()->where('name', 'users.view')->firstOrFail();
        $usersManage = Permission::query()->where('name', 'users.manage')->firstOrFail();

        $delegate = $this->userWithRole(Role::ADMINISTRATOR);

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/roles/{$adminRole->id}/permissions", [
            'permission_ids' => [$usersView->id, $usersManage->id],
        ])->assertOk()
            ->assertJsonPath('data.permissions', ['users.view', 'users.manage']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions.updated',
            'entity_type' => Role::class,
            'entity_id' => $adminRole->id,
        ]);

        Sanctum::actingAs($delegate);

        $this->postJson('/api/v1/users', [
            'name' => 'Delegated User',
            'email' => 'delegated@spiceroute.dev',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ])->assertCreated();
    }

    public function test_only_an_owner_may_assign_the_owner_role(): void
    {
        $delegate = $this->userWithRole(Role::ADMINISTRATOR);
        $delegateRole = Role::query()->where('slug', Role::ADMINISTRATOR)->firstOrFail();
        $delegateRole->permissions()->syncWithoutDetaching(
            Permission::query()->whereIn('name', ['users.view', 'users.manage'])->pluck('id')
        );

        $owner = $this->userWithRole(Role::OWNER);
        $ownerRole = Role::query()->where('slug', Role::OWNER)->firstOrFail();

        Sanctum::actingAs($delegate);

        $this->putJson("/api/v1/users/{$owner->id}/roles", [
            'role_ids' => [$ownerRole->id],
        ])->assertForbidden();
    }

    public function test_last_owner_cannot_be_removed_or_demoted(): void
    {
        $owner = $this->userWithRole(Role::OWNER);

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/users/{$owner->id}/roles", [
            'role_ids' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('roles');

        $this->deleteJson("/api/v1/users/{$owner->id}")->assertForbidden();
    }

    public function test_owner_role_permissions_cannot_be_restricted(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $ownerRole = Role::query()->where('slug', Role::OWNER)->firstOrFail();

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/roles/{$ownerRole->id}/permissions", [
            'permission_ids' => [],
        ])->assertForbidden();

        $this->assertCount(
            count(PermissionCatalog::names()),
            $ownerRole->permissions()->pluck('name')
        );
    }

    public function test_system_roles_cannot_be_deleted(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $salesmanRole = Role::query()->where('slug', Role::SALESMAN)->firstOrFail();

        Sanctum::actingAs($owner);

        $this->deleteJson("/api/v1/roles/{$salesmanRole->id}")->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $salesmanRole->id]);
    }

    public function test_role_assigned_to_users_cannot_be_deleted(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $role = Role::query()->create([
            'name' => 'Temporary Auditor',
            'slug' => 'temporary-auditor',
            'description' => null,
            'is_system' => false,
        ]);
        $assigned = User::factory()->create();
        $assigned->assignRole($role);

        Sanctum::actingAs($owner);

        $this->deleteJson("/api/v1/roles/{$role->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_owner_can_sync_roles_and_user_role_changes_are_audited(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $user = User::factory()->create();
        $salesmanRole = Role::query()->where('slug', Role::SALESMAN)->firstOrFail();

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/users/{$user->id}/roles", [
            'role_ids' => [$salesmanRole->id],
        ])->assertOk()
            ->assertJsonPath('data.roles.0.slug', Role::SALESMAN);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.roles.updated',
            'entity_type' => User::class,
            'entity_id' => $user->id,
        ]);
    }

    public function test_audit_logs_are_visible_to_owner_and_append_only(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        $user = User::factory()->create();
        $salesmanRole = Role::query()->where('slug', Role::SALESMAN)->firstOrFail();

        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/users/{$user->id}/roles", [
            'role_ids' => [$salesmanRole->id],
        ])->assertOk();

        $this->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'user.roles.updated')
            ->assertJsonPath('data.0.user.email', $owner->email);

        $log = AuditLog::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    private function userWithRole(string $slug, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($slug);

        return $user;
    }
}
