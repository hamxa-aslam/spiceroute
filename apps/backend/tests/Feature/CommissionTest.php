<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BusinessSetting;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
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

class CommissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_commission_is_proportional_to_collected_payments_and_reverses_on_payment_reversal(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant, $employee] = $this->salesFixture();
        $this->configureAccounts();

        CommissionRule::query()->create([
            'scope' => 'salesman',
            'reference_id' => $employee->id,
            'rate_type' => 'percent',
            'rate' => 10,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'salesman_id' => $employee->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk();

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');

        // Partial payment 100 of 300 => commission 10.
        $p1 = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 100,
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated()->json('data');

        $commission = Commission::query()->where('sales_invoice_id', $invoice['id'])->first();
        $this->assertNotNull($commission);
        $this->assertEquals('earned', $commission->status);
        $this->assertEquals(10.0, (float) $commission->commission_amount);

        // Second partial payment 200 => total collected 300, commission 30.
        $p2 = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 200,
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated()->json('data');

        $commission->refresh();
        $this->assertEquals(30.0, (float) $commission->commission_amount);
        $this->assertEquals('earned', $commission->status);

        // Reverse second payment => commission drops back to 10.
        $this->postJson("/api/v1/payments/{$p2['id']}/reverse", ['reason' => 'mistake'])->assertOk();
        $commission->refresh();
        $this->assertEquals(10.0, (float) $commission->commission_amount);
        $this->assertEquals('earned', $commission->status);

        // Reverse first payment => commission reversed to zero.
        $this->postJson("/api/v1/payments/{$p1['id']}/reverse", ['reason' => 'mistake'])->assertOk();
        $commission->refresh();
        $this->assertEquals(0.0, (float) $commission->commission_amount);
        $this->assertEquals('reversed', $commission->status);
    }

    private function configureAccounts(): void
    {
        $cash = Account::query()->create(['code' => '1000', 'name' => 'Cash', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $bank = Account::query()->create(['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $ar = Account::query()->create(['code' => '1200', 'name' => 'AR', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $ap = Account::query()->create(['code' => '2000', 'name' => 'AP', 'type' => 'liability', 'is_system' => false, 'is_active' => true]);
        $rev = Account::query()->create(['code' => '4000', 'name' => 'Sales Revenue', 'type' => 'income', 'is_system' => false, 'is_active' => true]);
        $inventory = Account::query()->create(['code' => '1300', 'name' => 'Inventory', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $cogs = Account::query()->create(['code' => '5000', 'name' => 'COGS', 'type' => 'expense', 'is_system' => false, 'is_active' => true]);
        foreach ([
            'accounting.cash_account' => $cash->id,
            'accounting.bank_account' => $bank->id,
            'accounting.ar_account' => $ar->id,
            'accounting.ap_account' => $ap->id,
            'accounting.sales_revenue_account' => $rev->id,
            'accounting.inventory_account' => $inventory->id,
            'accounting.cogs_account' => $cogs->id,
        ] as $key => $value) {
            BusinessSetting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value, 'group' => 'accounting']);
        }
    }

    /**
     * @return array{0: Customer, 1: StockLocation, 2: ProductVariant, 3: Employee}
     */
    private function salesFixture(): array
    {
        $unit = Unit::query()->create(['name' => 'Kilogram', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Red Chili', 'sku' => 'SKU-CHILI-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'SKU-CHILI-1-1KG', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'sell_unit_id' => $unit->id, 'cost_price' => 80, 'sell_price' => 150, 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Walk-in', 'is_active' => true]);
        $supplier = Supplier::query()->create(['name' => 'Supplier A', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main WH', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main WH - Main', 'is_active' => true]);
        $employee = Employee::query()->create(['employee_no' => 'EMP-001', 'name' => 'Salesman 1', 'role' => 'salesman', 'is_active' => true]);

        // Seed stock.
        $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 80]],
        ])->assertCreated();
        $purchase = \App\Models\Purchase::query()->latest('id')->first();
        $this->postJson("/api/v1/purchases/{$purchase->id}/confirm", ['stock_location_id' => $location->id])->assertOk();

        return [$customer, $location, $variant, $employee];
    }

    public function test_unpaid_invoice_creates_no_commission_and_full_payment_earns_full_commission(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $employee] = $this->salesFixture();
        $this->configureAccounts();

        CommissionRule::query()->create([
            'scope' => 'salesman',
            'reference_id' => $employee->id,
            'rate_type' => 'percent',
            'rate' => 5,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'salesman_id' => $employee->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]], // total 300
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        // Unpaid: no confirmed allocations => no commission row.
        $this->assertEquals(0, Commission::query()->where('sales_invoice_id', $invoice['id'])->count());

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 300,
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated();

        $commission = Commission::query()->where('sales_invoice_id', $invoice['id'])->firstOrFail();
        $this->assertEquals('earned', $commission->status);
        $this->assertEquals(300.00, (float) $commission->base_amount); // collected base
        $this->assertEquals(15.00, (float) $commission->commission_amount); // 5% of 300
    }

    public function test_sales_return_reduces_commission_and_duplicate_allocations_are_blocked(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $employee] = $this->salesFixture();
        $this->configureAccounts();

        CommissionRule::query()->create([
            'scope' => 'salesman',
            'reference_id' => $employee->id,
            'rate_type' => 'percent',
            'rate' => 10,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'salesman_id' => $employee->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]], // total 300
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $payment = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 300,
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated()->json('data');

        $commission = Commission::query()->where('sales_invoice_id', $invoice['id'])->firstOrFail();
        $this->assertEquals(30.00, (float) $commission->commission_amount); // 10% of 300

        // Duplicate allocation blocked.
        $this->postJson("/api/v1/payments/{$payment['id']}/allocate", [
            'invoice_id' => $invoice['id'],
            'amount' => 1,
        ])->assertStatus(422);
        $this->assertEquals(1, Commission::query()->where('sales_invoice_id', $invoice['id'])->count());

        // Confirmed sales return (1 item = 150) reduces net sale to 150; collected 300 capped to netSale 150 => commission 15.
        $ret = $this->postJson('/api/v1/sales-returns', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'reason' => 'Damaged',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 150, 'condition' => 'damaged']],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-returns/{$ret['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $commission->refresh();
        $this->assertEquals('earned', $commission->status);
        $this->assertEquals(150.00, (float) $commission->base_amount); // min(collected 300, netSale 150)
        $this->assertEquals(15.00, (float) $commission->commission_amount); // 10% of 150
        $this->assertEquals(1, Commission::query()->where('sales_invoice_id', $invoice['id'])->count()); // no duplicate
    }

    public function test_cancelled_invoice_reverses_commission_and_fixed_rule_is_prorated(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $employee] = $this->salesFixture();
        $this->configureAccounts();

        CommissionRule::query()->create([
            'scope' => 'salesman',
            'reference_id' => $employee->id,
            'rate_type' => 'fixed',
            'rate' => 60, // fixed 60 for fully collected net sale
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'salesman_id' => $employee->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]], // total 300
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $methodId,
            'amount' => 150, // half collected
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated();

        $commission = Commission::query()->where('sales_invoice_id', $invoice['id'])->firstOrFail();
        $this->assertEquals('earned', $commission->status);
        $this->assertEquals(150.00, (float) $commission->base_amount);
        $this->assertEquals(30.00, (float) $commission->commission_amount); // 60 * (150/300)

        // Cancellation scenario: service treats cancelled/void as blocked (earnedBase 0).
        $invoiceModel = \App\Models\SalesInvoice::query()->findOrFail($invoice['id']);
        $invoiceModel->update(['status' => 'cancelled']);
        app(\App\Support\CommissionService::class)->syncForInvoice($invoiceModel->id);

        $commission->refresh();
        $this->assertEquals('reversed', $commission->status);
        $this->assertEquals(0.00, (float) $commission->commission_amount);
        $this->assertEquals(1, Commission::query()->where('sales_invoice_id', $invoice['id'])->count());
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);
        return $user;
    }
}

