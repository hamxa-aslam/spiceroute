<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BusinessSetting;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\InventoryBalance;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SalesInvoiceCancelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_confirmed_invoice_cancel_reverses_stock_accounting_and_commission_and_is_idempotent(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $employee] = $this->salesFixture();
        $this->configureAccounts();
        app(\App\Support\InventoryService::class)->recordMovement([
            'stock_location_id' => $location->id, 'variant_id' => $variant->id,
            'quantity' => '2', 'unit_cost' => '100', 'movement_type' => 'purchase_in',
            'reference_type' => 'seed', 'reference_id' => 1, 'occurred_at' => now(), 'created_by' => $owner->id,
        ]);

        CommissionRule::query()->create([
            'scope' => 'salesman', 'reference_id' => $employee->id,
            'rate_type' => 'percent', 'rate' => 10, 'effective_from' => now()->subDay(), 'is_active' => true,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'salesman_id' => $employee->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $balanceAfterConfirm = (float) InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->value('quantity');
        $this->assertSame(0.0, $balanceAfterConfirm);
        $this->assertDatabaseHas('journal_entries', ['reference_type' => SalesInvoice::class, 'reference_id' => $invoice['id'], 'memo' => "[auto:sale_confirmed] Sale confirmed {$invoice['invoice_no']}"]);

        $cancel = $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/cancel", ['reason' => 'Customer cancelled'])->assertOk()->json('data');
        $this->assertSame('cancelled', $cancel['status']);

        $balanceAfterCancel = (float) InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->value('quantity');
        $this->assertSame(2.0, $balanceAfterCancel);

        $this->assertDatabaseHas('journal_entries', ['reference_type' => SalesInvoice::class, 'reference_id' => $invoice['id'], 'memo' => "[auto:sale_cancelled] Sale cancelled {$invoice['invoice_no']}: Customer cancelled"]);
        $this->assertSame(1, JournalEntry::query()->where('reference_type', SalesInvoice::class)->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_cancelled]%')->count());
        $this->assertSame(1, JournalEntry::query()->where('reference_type', SalesInvoice::class)->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_confirmed]%')->count());

        $commission = Commission::query()->where('sales_invoice_id', $invoice['id'])->first();
        // no payment collected; no commission row or reversed zero row is acceptable; after cancel sync there should be no earned commission
        $this->assertTrue($commission === null || ($commission->status === 'reversed' && (float) $commission->commission_amount === 0.0));

        // duplicate cancel: idempotent, no duplicate reversal/movement
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/cancel", ['reason' => 'Duplicate'])->assertOk()->json('data');
        $this->assertSame(2.0, (float) InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->value('quantity'));
        $this->assertSame(1, JournalEntry::query()->where('reference_type', SalesInvoice::class)->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_cancelled]%')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'sales_invoice.cancelled', 'entity_type' => SalesInvoice::class, 'entity_id' => $invoice['id']]);
    }

    public function test_confirmed_invoice_cancel_blocked_when_confirmed_payments_exist(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->salesFixture(false);
        $this->configureAccounts();
        app(\App\Support\InventoryService::class)->recordMovement([
            'stock_location_id' => $location->id, 'variant_id' => $variant->id,
            'quantity' => '1', 'unit_cost' => '80', 'movement_type' => 'purchase_in',
            'reference_type' => 'seed', 'reference_id' => 1, 'occurred_at' => now(), 'created_by' => $owner->id,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 50,
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated();

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/cancel", ['reason' => 'Should fail'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);

        $this->assertSame('confirmed', SalesInvoice::query()->findOrFail($invoice['id'])->status);
        $this->assertSame(0, JournalEntry::query()->where('reference_type', SalesInvoice::class)->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_cancelled]%')->count());
    }

    public function test_draft_invoice_cancel_does_not_post_reversal_and_blocks_without_reason(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->salesFixture(false);
        $this->configureAccounts();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/cancel", [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/cancel", ['reason' => 'Draft not needed'])->assertOk();
        $this->assertSame('cancelled', SalesInvoice::query()->findOrFail($invoice['id'])->status);
        $this->assertSame(0, JournalEntry::query()->where('reference_type', SalesInvoice::class)->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_cancelled]%')->count());
    }

    private function salesFixture(bool $withEmployee = true): array
    {
        $warehouse = Warehouse::query()->create(['name' => 'W', 'code' => 'W-'.uniqid(), 'is_active' => true]);
        $location = StockLocation::query()->create(['name' => 'Main', 'code' => 'L-'.uniqid(), 'warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'is_default' => true, 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'C', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Pc', 'symbol' => 'pc', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Tea', 'sku' => 'T-'.uniqid(), 'base_unit_id' => $unit->id, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '500g', 'sku' => 'V-'.uniqid(), 'stock_unit_id' => $unit->id, 'sell_unit_id' => $unit->id, 'cost_price' => 80, 'sell_price' => 150, 'is_active' => true]);
        $employee = null;
        if ($withEmployee) {
            $employee = Employee::query()->create(['employee_no' => 'EMP-'.uniqid(), 'name' => 'Salesman', 'role' => 'salesman', 'is_active' => true]);
        }
        return [$customer, $location, $variant, $employee];
    }

    private function configureAccounts(): void
    {
        $cash = Account::query()->create(['code' => '1000', 'name' => 'Cash', 'type' => 'asset', 'is_active' => true]);
        $bank = Account::query()->create(['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'is_active' => true]);
        $ar = Account::query()->create(['code' => '1200', 'name' => 'AR', 'type' => 'asset', 'is_active' => true]);
        $inventory = Account::query()->create(['code' => '1300', 'name' => 'Inventory', 'type' => 'asset', 'is_active' => true]);
        $ap = Account::query()->create(['code' => '2000', 'name' => 'AP', 'type' => 'liability', 'is_active' => true]);
        $revenue = Account::query()->create(['code' => '4000', 'name' => 'Revenue', 'type' => 'income', 'is_active' => true]);
        $cogs = Account::query()->create(['code' => '5000', 'name' => 'COGS', 'type' => 'expense', 'is_active' => true]);
        foreach ([
            'accounting.cash_account' => $cash->id,
            'accounting.bank_account' => $bank->id,
            'accounting.ar_account' => $ar->id,
            'accounting.inventory_account' => $inventory->id,
            'accounting.ap_account' => $ap->id,
            'accounting.sales_revenue_account' => $revenue->id,
            'accounting.cogs_account' => $cogs->id,
        ] as $key => $value) {
            BusinessSetting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value, 'group' => 'accounting']);
        }
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);
        return $user;
    }
}
