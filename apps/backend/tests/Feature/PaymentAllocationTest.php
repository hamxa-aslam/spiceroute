<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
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

class PaymentAllocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_unallocated_payment_can_be_applied_to_invoice_as_advance(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        [$customer, $location, $variant] = $this->salesFixture();
        $cashId = PaymentMethod::query()->where('slug', 'cash')->value('id');

        // Advance / unallocated payment (no invoice)
        $payment = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id,
            'payment_method_id' => $cashId,
            'amount' => 100,
            'received_at' => now()->toISOString(),
        ])->assertCreated()->json('data');

        $this->assertNull($payment['invoice_id']);
        $this->assertCount(0, $payment['allocations']);

        // Create and confirm invoice
        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 150]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        // Apply advance to invoice
        $allocated = $this->postJson("/api/v1/payments/{$payment['id']}/allocate", [
            'invoice_id' => $invoice['id'],
            'amount' => 100,
        ])->assertOk()->json('data');

        $this->assertCount(1, $allocated['allocations']);
        $this->assertEquals(100.0, (float) $allocated['allocations'][0]['amount']);

        $updatedInvoice = $this->getJson("/api/v1/sales-invoices/{$invoice['id']}")->assertOk()->json('data');
        $this->assertEquals(100.0, (float) $updatedInvoice['paid_amount']);
        $this->assertEquals(200.0, (float) $updatedInvoice['balance']);
        $this->assertEquals('partial', $updatedInvoice['payment_status']);

        // Cannot over-allocate
        $this->postJson("/api/v1/payments/{$payment['id']}/allocate", [
            'invoice_id' => $invoice['id'],
            'amount' => 1,
        ])->assertStatus(422);
    }

    /** @return array{0: Customer, 1: StockLocation, 2: ProductVariant} */
    private function salesFixture(float $stockQty = 10): array
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Turmeric', 'sku' => 'TUR-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'TUR-1-1KG', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        ProductPrice::query()->create(['variant_id' => $variant->id, 'cost_price' => 80, 'minimum_selling_price' => 100, 'standard_selling_price' => 150, 'effective_from' => now(), 'created_by' => null]);
        $supplier = Supplier::query()->create(['name' => 'S1', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Customer A', 'is_active' => true]);
        $purchase = $this->postJson('/api/v1/purchases', ['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => now()->toDateString(), 'items' => [['variant_id' => $variant->id, 'quantity' => $stockQty, 'unit_cost' => 80]]])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
        return [$customer, $location, $variant];
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);
        return $user;
    }
}
