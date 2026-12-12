<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryBalance;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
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

class PhaseThreeSalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_credit_sale_partial_payment_and_receivables_match_ledger(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk()->assertJsonPath('data.payment_status', 'unpaid');

        $cashId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice['id'],
            'payment_method_id' => $cashId,
            'amount' => 100,
            'received_at' => now()->toISOString(),
        ])->assertCreated();

        $updated = $this->getJson("/api/v1/sales-invoices/{$invoice['id']}")->assertOk()->json('data');
        $this->assertEquals('partial', $updated['payment_status']);
        $this->assertEquals(100.0, (float) $updated['paid_amount']);
        $this->assertEquals(200.0, (float) $updated['balance']);

        $customerData = $this->getJson("/api/v1/customers/{$customer->id}")->assertOk()->json('data');
        // opening 0 + invoiced 300 - returns 0 - payments 100 = 200
        $this->assertEquals(200.0, (float) $customerData['outstanding_balance']);
    }

    public function test_oversell_prevention_on_sale_confirmation(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture(stockQty: 1);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 5, 'unit_price' => 150],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertStatus(422);

        $this->assertEquals('draft', SalesInvoice::query()->find($invoice['id'])->status);
    }

    public function test_sellable_return_restocks_inventory_and_updates_ledger(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture(stockQty: 10);

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 3, 'unit_price' => 150],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk();

        $balanceAfterSale = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(7.0, (float) $balanceAfterSale->quantity);

        $salesReturn = $this->postJson('/api/v1/sales-returns', [
            'invoice_id' => $invoice['id'],
            'customer_id' => $customer->id,
            'reason' => 'Customer returned',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 150, 'condition' => 'sellable'],
            ],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-returns/{$salesReturn['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk();

        $balanceAfterReturn = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(8.0, (float) $balanceAfterReturn->quantity);

        $customerData = $this->getJson("/api/v1/customers/{$customer->id}")->assertOk()->json('data');
        // invoiced 450 - returns 150 = 300
        $this->assertEquals(300.0, (float) $customerData['outstanding_balance']);
    }

    public function test_invoice_line_snapshots_are_immutable(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 150],
            ],
        ])->assertCreated()->json('data');

        $item = SalesInvoiceItem::query()->where('sales_invoice_id', $invoice['id'])->firstOrFail();
        $originalPrice = $item->unit_price;
        $originalCost = $item->cost_snapshot;
        $originalName = $item->product_name_snapshot;

        // Change source data
        ProductVariant::query()->where('id', $variant->id)->update(['name' => 'Changed']);
        Product::query()->where('id', $variant->product_id)->update(['name' => 'Changed Product']);
        ProductPrice::query()->where('variant_id', $variant->id)->update(['cost_price' => 999, 'standard_selling_price' => 999]);

        $item->refresh();
        $this->assertEquals($originalPrice, $item->unit_price);
        $this->assertEquals($originalCost, $item->cost_snapshot);
        $this->assertEquals($originalName, $item->product_name_snapshot);

        $this->expectException(\LogicException::class);
        $item->update(['unit_price' => 1]);
    }

    public function test_sales_order_can_convert_to_draft_invoice(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture();

        $order = $this->postJson('/api/v1/sales-orders', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]],
        ])->assertCreated()->json('data');

        $invoice = $this->postJson("/api/v1/sales-orders/{$order['id']}/convert-to-invoice", [
            'invoice_date' => now()->toDateString(),
        ])->assertCreated()->json('data');

        $this->assertEquals('draft', $invoice['status']);
        $this->assertEquals($order['id'], $invoice['sales_order_id']);
        $this->assertEquals(300.0, (float) $invoice['total']);
        $this->assertCount(1, $invoice['items']);
    }

    /**
     * @return array{0: Customer, 1: StockLocation, 2: ProductVariant}
     */
    private function salesFixture(float $stockQty = 10): array
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Turmeric', 'sku' => 'TUR-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'name' => '1kg', 'sku' => 'TUR-1-1KG', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true,
        ]);
        ProductPrice::query()->create([
            'variant_id' => $variant->id, 'cost_price' => 80, 'minimum_selling_price' => 100, 'standard_selling_price' => 150,
            'effective_from' => now(), 'created_by' => null,
        ]);
        $supplier = Supplier::query()->create(['name' => 'S1', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Customer A', 'is_active' => true]);

        $this->receive($supplier, $warehouse, $location, $variant, $stockQty, 80);

        return [$customer, $location, $variant];
    }

    private function receive(Supplier $supplier, Warehouse $warehouse, StockLocation $location, ProductVariant $variant, float $qty, float $cost): void
    {
        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => $qty, 'unit_cost' => $cost]],
        ])->assertCreated()->json();

        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
