<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Purchase;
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

class PhaseSevenExtensionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_quotation_converts_to_sales_order_and_delivery_status_updates(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->fixture();

        $quote = $this->postJson('/api/v1/quotations', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'quote_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 100]],
        ])->assertCreated()->json('data');

        $order = $this->postJson("/api/v1/quotations/{$quote['id']}/convert-to-order")
            ->assertCreated()->json('data');
        $this->assertEquals('draft', $order['status']);

        $this->postJson("/api/v1/sales-orders/{$order['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/delivery-status", ['delivery_status' => 'delivered'])
            ->assertOk()->assertJsonPath('data.delivery_status', 'delivered');

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/delivery-status", ['delivery_status' => 'delivered'])
            ->assertOk()->assertJsonPath('data.delivery_status', 'delivered');
    }

    public function test_payment_verify_and_reverse_update_invoice_balance(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->fixture();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $cashId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $payment = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id, 'invoice_id' => $invoice['id'], 'payment_method_id' => $cashId,
            'amount' => 50, 'received_at' => now()->toISOString(), 'status' => 'pending',
        ])->assertCreated()->json('data');
        $this->assertEquals('pending', $payment['status']);

        $this->postJson("/api/v1/payments/{$payment['id']}/verify")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $inv = $this->getJson("/api/v1/sales-invoices/{$invoice['id']}")->assertOk()->json('data');
        $this->assertEquals(50.0, (float) $inv['paid_amount']);

        $this->postJson("/api/v1/payments/{$payment['id']}/reverse", ['reason' => 'Entry error'])
            ->assertOk()->assertJsonPath('data.status', 'reversed');
        $inv2 = $this->getJson("/api/v1/sales-invoices/{$invoice['id']}")->assertOk()->json('data');
        $this->assertEquals(0.0, (float) $inv2['paid_amount']);
        $this->assertEquals('unpaid', $inv2['payment_status']);
    }

    public function test_purchase_return_and_stock_count_adjust_inventory(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [, $location, $variant, $supplier] = $this->fixture();

        $purchase = Purchase::query()->latest('id')->firstOrFail();
        $ret = $this->postJson('/api/v1/purchase-returns', [
            'purchase_id' => $purchase->id,
            'supplier_id' => $supplier->id,
            'reason' => 'Damaged',
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_cost' => 50, 'condition' => 'damaged']],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/purchase-returns/{$ret['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
        $bal = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(9.0, (float) $bal->quantity);

        $count = $this->postJson('/api/v1/stock-counts', [
            'location_id' => $location->id,
            'items' => [['variant_id' => $variant->id, 'counted_quantity' => 8]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/stock-counts/{$count['id']}/confirm")->assertOk();
        $bal2 = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(8.0, (float) $bal2->quantity);
    }

    public function test_statements_and_financial_reports_return_real_data(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $supplier] = $this->fixture();

        $this->getJson("/api/v1/reports/customer-statement/{$customer->id}")->assertOk()->assertJsonPath('data.customer.id', $customer->id);
        $this->getJson("/api/v1/reports/supplier-statement/{$supplier->id}")->assertOk()->assertJsonPath('data.supplier.id', $supplier->id);

        $cashAcc = Account::query()->create(['code' => '1000', 'name' => 'Cash', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $revAcc = Account::query()->create(['code' => '4000', 'name' => 'Sales', 'type' => 'income', 'is_system' => false, 'is_active' => true]);
        CashAccount::query()->create(['name' => 'Main Cash', 'account_id' => $cashAcc->id, 'opening_balance' => 100, 'is_active' => true]);
        $entry = JournalEntry::query()->create(['journal_no' => 'JE-T1', 'entry_date' => now()->toDateString(), 'memo' => 'Test', 'status' => 'draft']);
        JournalLine::query()->create(['journal_entry_id' => $entry->id, 'account_id' => $cashAcc->id, 'debit' => 50, 'credit' => 0]);
        JournalLine::query()->create(['journal_entry_id' => $entry->id, 'account_id' => $revAcc->id, 'debit' => 0, 'credit' => 50]);
        $entry->update(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $owner->id]);

        $tb = $this->getJson('/api/v1/reports/trial-balance')->assertOk()->json('data');
        $this->assertEquals($tb['total_debit'], $tb['total_credit']);
        $this->getJson('/api/v1/reports/profit-loss')->assertOk()->assertJsonPath('data.income', 50);
        $bs = $this->getJson('/api/v1/reports/balance-sheet')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(50, (float) $bs['assets']);
        $this->getJson('/api/v1/reports/cash-bank')->assertOk()->assertJsonPath('data.total', 150);
    }

    private function fixture(): array
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Chili', 'sku' => 'CH-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CH-1-1', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        ProductPrice::query()->create(['variant_id' => $variant->id, 'cost_price' => 50, 'minimum_selling_price' => 80, 'standard_selling_price' => 100, 'effective_from' => now(), 'created_by' => null]);
        $supplier = Supplier::query()->create(['name' => 'Sup', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'WH', 'code' => 'WH1', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Cust', 'is_active' => true]);

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 50]],
        ])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        return [$customer, $location, $variant, $supplier];
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
