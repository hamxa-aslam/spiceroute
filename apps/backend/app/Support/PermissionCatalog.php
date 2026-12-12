<?php

namespace App\Support;

final class PermissionCatalog
{
    public const USERS_VIEW = 'users.view';

    public const USERS_MANAGE = 'users.manage';

    public const ROLES_VIEW = 'roles.view';

    public const ROLES_MANAGE = 'roles.manage';

    public const AUDIT_VIEW = 'audit.view';

    public const SETTINGS_VIEW = 'settings.view';

    public const SETTINGS_MANAGE = 'settings.manage';

    /**
     * @return array<int, array{name: string, group: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            // Governance
            ['name' => self::USERS_VIEW, 'group' => 'Governance', 'description' => 'View user accounts and their role assignments.'],
            ['name' => self::USERS_MANAGE, 'group' => 'Governance', 'description' => 'Create users and change their role assignments.'],
            ['name' => self::ROLES_VIEW, 'group' => 'Governance', 'description' => 'View roles and the permission matrix.'],
            ['name' => self::ROLES_MANAGE, 'group' => 'Governance', 'description' => 'Create roles and change role permissions.'],
            ['name' => self::AUDIT_VIEW, 'group' => 'Governance', 'description' => 'Read the append-only audit trail.'],
            ['name' => self::SETTINGS_VIEW, 'group' => 'Governance', 'description' => 'View business settings.'],
            ['name' => self::SETTINGS_MANAGE, 'group' => 'Governance', 'description' => 'Change business settings, payment methods and document numbering.'],

            // Catalogue
            ['name' => 'products.view', 'group' => 'Catalogue', 'description' => 'View products, variants and prices.'],
            ['name' => 'products.create', 'group' => 'Catalogue', 'description' => 'Create products, variants and categories.'],
            ['name' => 'products.update', 'group' => 'Catalogue', 'description' => 'Update products, variants and categories.'],
            ['name' => 'products.archive', 'group' => 'Catalogue', 'description' => 'Archive products, variants and categories.'],
            ['name' => 'products.pricing', 'group' => 'Catalogue', 'description' => 'Manage cost, minimum and standard selling prices.'],
            ['name' => 'products.images', 'group' => 'Catalogue', 'description' => 'Manage product images.'],
            ['name' => 'suppliers.view', 'group' => 'Catalogue', 'description' => 'View suppliers and supplier history.'],
            ['name' => 'suppliers.create', 'group' => 'Catalogue', 'description' => 'Create supplier records.'],
            ['name' => 'suppliers.update', 'group' => 'Catalogue', 'description' => 'Update supplier records and opening balances.'],
            ['name' => 'warehouses.view', 'group' => 'Catalogue', 'description' => 'View warehouses and stock locations.'],
            ['name' => 'warehouses.manage', 'group' => 'Catalogue', 'description' => 'Create and update warehouses and stock locations.'],

            // Inventory
            ['name' => 'inventory.view', 'group' => 'Inventory', 'description' => 'View stock, balances and movement history.'],
            ['name' => 'inventory.receive', 'group' => 'Inventory', 'description' => 'Receive supplier stock inward.'],
            ['name' => 'inventory.transfer', 'group' => 'Inventory', 'description' => 'Transfer stock between locations.'],
            ['name' => 'inventory.adjust', 'group' => 'Inventory', 'description' => 'Create reasoned stock adjustments.'],
            ['name' => 'inventory.adjust.approve', 'group' => 'Inventory', 'description' => 'Approve stock adjustments.'],
            ['name' => 'inventory.count', 'group' => 'Inventory', 'description' => 'Perform stock counts.'],
            ['name' => 'purchases.view', 'group' => 'Inventory', 'description' => 'View purchases and purchase returns.'],
            ['name' => 'purchases.receive', 'group' => 'Inventory', 'description' => 'Confirm purchase receipts.'],
            ['name' => 'purchases.return', 'group' => 'Inventory', 'description' => 'Record purchase returns to suppliers.'],

            // Customers and sales
            ['name' => 'customers.view', 'group' => 'Sales', 'description' => 'View customers, distributors and pricing.'],
            ['name' => 'customers.create', 'group' => 'Sales', 'description' => 'Create customers and distributors.'],
            ['name' => 'customers.update', 'group' => 'Sales', 'description' => 'Update customers and customer pricing.'],
            ['name' => 'sales.view', 'group' => 'Sales', 'description' => 'View orders, invoices and returns.'],
            ['name' => 'sales.create', 'group' => 'Sales', 'description' => 'Create orders and sales invoices.'],
            ['name' => 'sales.discount', 'group' => 'Sales', 'description' => 'Apply discounts to sales.'],
            ['name' => 'sales.override_minimum_price', 'group' => 'Sales', 'description' => 'Sell below the minimum price with a recorded reason.'],
            ['name' => 'sales.credit_override', 'group' => 'Sales', 'description' => 'Override customer credit limit with a recorded reason.'],
            ['name' => 'sales.cancel', 'group' => 'Sales', 'description' => 'Cancel posted sales with an auditable reversal.'],
            ['name' => 'sales.return', 'group' => 'Sales', 'description' => 'Record sales returns.'],
            ['name' => 'payments.view', 'group' => 'Sales', 'description' => 'View payments and receipts.'],
            ['name' => 'payments.create', 'group' => 'Sales', 'description' => 'Record customer and supplier payments.'],
            ['name' => 'payments.verify', 'group' => 'Sales', 'description' => 'Verify payments where the workflow requires it.'],
            ['name' => 'payments.reverse', 'group' => 'Sales', 'description' => 'Reverse payments with an auditable record.'],

            // Distribution
            ['name' => 'employees.manage', 'group' => 'Distribution', 'description' => 'Manage employees, salary records, wages and advances.'],
            ['name' => 'commissions.view', 'group' => 'Distribution', 'description' => 'View commissions and salesman performance.'],
            ['name' => 'commissions.manage', 'group' => 'Distribution', 'description' => 'Configure, approve and settle commissions.'],
            ['name' => 'distribution.manage', 'group' => 'Distribution', 'description' => 'Manage vehicles and distribution configuration.'],
            ['name' => 'trips.create', 'group' => 'Distribution', 'description' => 'Create trips and assign salesmen.'],
            ['name' => 'trips.load', 'group' => 'Distribution', 'description' => 'Prepare loading sheets.'],
            ['name' => 'trips.approve', 'group' => 'Distribution', 'description' => 'Approve loading sheets and transfer stock to vehicles.'],
            ['name' => 'trips.return', 'group' => 'Distribution', 'description' => 'Record trip returns and stock classification.'],
            ['name' => 'trips.settle', 'group' => 'Distribution', 'description' => 'Settle and approve trip reconciliation.'],

            // Finance
            ['name' => 'finance.view', 'group' => 'Finance', 'description' => 'View cash, bank, receivables, payables and financial summaries.'],
            ['name' => 'finance.manage', 'group' => 'Finance', 'description' => 'Manage cash and bank accounts and financial configuration.'],
            ['name' => 'accounting.view', 'group' => 'Finance', 'description' => 'View the chart of accounts, journals and ledgers.'],
            ['name' => 'accounting.manage', 'group' => 'Finance', 'description' => 'Manage the chart of accounts and posting mappings.'],
            ['name' => 'accounting.post', 'group' => 'Finance', 'description' => 'Post and reverse journal entries.'],
            ['name' => 'accounting.close_period', 'group' => 'Finance', 'description' => 'Close or reopen accounting periods and control posting windows.'],
            ['name' => 'expenses.view', 'group' => 'Finance', 'description' => 'View expenses.'],
            ['name' => 'expenses.create', 'group' => 'Finance', 'description' => 'Record expenses.'],
            ['name' => 'expenses.approve', 'group' => 'Finance', 'description' => 'Approve expenses.'],
            ['name' => 'reports.view', 'group' => 'Finance', 'description' => 'View operational and financial reports.'],
            ['name' => 'reports.export', 'group' => 'Finance', 'description' => 'Export and print reports.'],

            // Mobile
            ['name' => 'mobile.access', 'group' => 'Mobile', 'description' => 'Access the salesman mobile application scope.'],
            ['name' => 'mobile.custom_requests.review', 'group' => 'Mobile', 'description' => 'Review custom product requests submitted by salesmen.'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_column(self::definitions(), 'name');
    }

    /**
     * @return array<int, string>
     */
    public static function owner(): array
    {
        return self::names();
    }

    /**
     * @return array<int, string>
     */
    public static function administrator(): array
    {
        return array_values(array_diff(self::names(), [
            self::USERS_MANAGE,
            self::ROLES_MANAGE,
            self::AUDIT_VIEW,
            self::SETTINGS_MANAGE,
            'finance.manage',
            'accounting.manage',
            'accounting.post',
            'accounting.close_period',
        ]));
    }

    /**
     * @return array<int, string>
     */
    public static function warehouseManager(): array
    {
        return [
            'products.view',
            'suppliers.view',
            'warehouses.view',
            'inventory.view',
            'inventory.receive',
            'inventory.transfer',
            'inventory.adjust',
            'inventory.count',
            'purchases.view',
            'purchases.receive',
            'purchases.return',
            'trips.load',
            'trips.return',
            'reports.view',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function accountant(): array
    {
        return [
            'customers.view',
            'suppliers.view',
            'purchases.view',
            'sales.view',
            'payments.view',
            'payments.create',
            'payments.verify',
            'payments.reverse',
            'finance.view',
            'finance.manage',
            'accounting.view',
            'accounting.manage',
            'accounting.post',
            'accounting.close_period',
            'expenses.view',
            'expenses.create',
            'expenses.approve',
            'reports.view',
            'reports.export',
            'commissions.view',
            self::SETTINGS_VIEW,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function salesman(): array
    {
        return [
            'mobile.access',
            'products.view',
            'customers.view',
            'customers.create',
            'sales.view',
            'sales.create',
            'payments.create',
            'commissions.view',
        ];
    }
}
