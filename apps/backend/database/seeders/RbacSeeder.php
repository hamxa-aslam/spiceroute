<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PermissionCatalog::definitions() as $definition) {
            Permission::query()->updateOrCreate(
                ['name' => $definition['name']],
                ['group' => $definition['group'], 'description' => $definition['description']],
            );
        }

        $roleDefinitions = [
            [
                'name' => 'Owner / Super Admin',
                'slug' => Role::OWNER,
                'description' => 'Full system access. Cannot be restricted.',
                'is_system' => true,
                'permissions' => PermissionCatalog::owner(),
            ],
            [
                'name' => 'Administrator',
                'slug' => Role::ADMINISTRATOR,
                'description' => 'Operational administrator with permissions assigned by Owner policy defaults.',
                'is_system' => true,
                'permissions' => PermissionCatalog::administrator(),
            ],
            [
                'name' => 'Warehouse Manager',
                'slug' => Role::WAREHOUSE_MANAGER,
                'description' => 'Inventory-focused access for receiving, movement, counts and warehouse operations.',
                'is_system' => true,
                'permissions' => PermissionCatalog::warehouseManager(),
            ],
            [
                'name' => 'Accountant / Finance Manager',
                'slug' => Role::ACCOUNTANT,
                'description' => 'Finance-focused access for payments, expenses, accounting and reports.',
                'is_system' => true,
                'permissions' => PermissionCatalog::accountant(),
            ],
            [
                'name' => 'Salesman',
                'slug' => Role::SALESMAN,
                'description' => 'Restricted operational access for assigned mobile and sales workflows.',
                'is_system' => true,
                'permissions' => PermissionCatalog::salesman(),
            ],
        ];

        foreach ($roleDefinitions as $definition) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_system' => $definition['is_system'],
                ],
            );

            $permissionIds = Permission::query()
                ->whereIn('name', $definition['permissions'])
                ->pluck('id')
                ->all();

            $role->permissions()->sync($permissionIds);
        }
    }
}
