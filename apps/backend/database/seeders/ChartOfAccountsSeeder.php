<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\BusinessSetting;
use Illuminate\Database\Seeder;

class ChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['code' => '1100', 'name' => 'Accounts Receivable', 'type' => 'asset', 'key' => 'accounting.ar_account'],
            ['code' => '1200', 'name' => 'Inventory', 'type' => 'asset', 'key' => 'accounting.inventory_account'],
            ['code' => '1110', 'name' => 'Cash on Hand', 'type' => 'asset', 'key' => 'accounting.cash_account'],
            ['code' => '1120', 'name' => 'Bank', 'type' => 'asset', 'key' => 'accounting.bank_account'],
            ['code' => '1130', 'name' => 'Employee Advances', 'type' => 'asset', 'key' => 'accounting.employee_advance_account'],
            ['code' => '2100', 'name' => 'Accounts Payable', 'type' => 'liability', 'key' => 'accounting.ap_account'],
            ['code' => '2200', 'name' => 'Customer Advances', 'type' => 'liability', 'key' => 'accounting.customer_advance_account'],
            ['code' => '2300', 'name' => 'Commission Payable', 'type' => 'liability', 'key' => 'accounting.commission_payable_account'],
            ['code' => '4100', 'name' => 'Sales Revenue', 'type' => 'income', 'key' => 'accounting.sales_revenue_account'],
            ['code' => '4200', 'name' => 'Sales Returns', 'type' => 'expense', 'key' => 'accounting.sales_returns_account'],
            ['code' => '5100', 'name' => 'Cost of Goods Sold', 'type' => 'expense', 'key' => 'accounting.cogs_account'],
            ['code' => '5200', 'name' => 'Purchase Returns', 'type' => 'income', 'key' => 'accounting.purchase_returns_account'],
            ['code' => '5300', 'name' => 'Inventory Adjustment / Write-off Expense', 'type' => 'expense', 'key' => 'accounting.inventory_adjustment_expense_account'],
            ['code' => '5400', 'name' => 'Trip Shortage / Variance Expense', 'type' => 'expense', 'key' => 'accounting.trip_shortage_variance_account'],
            ['code' => '5500', 'name' => 'Salaries & Wages Expense', 'type' => 'expense', 'key' => 'accounting.salaries_wages_expense_account'],
            ['code' => '5600', 'name' => 'Commission Expense', 'type' => 'expense', 'key' => 'accounting.commission_expense_account'],
        ];

        foreach ($defaults as $def) {
            $account = Account::query()->updateOrCreate(
                ['code' => $def['code']],
                ['name' => $def['name'], 'type' => $def['type'], 'is_system' => true, 'is_active' => true]
            );
            BusinessSetting::query()->updateOrCreate(
                ['key' => $def['key']],
                ['value' => (string) $account->id, 'group' => 'accounting']
            );
        }
    }
}
