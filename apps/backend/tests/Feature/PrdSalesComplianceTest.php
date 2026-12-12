<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesOrder;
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

class PrdSalesComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_sales_order_below_min_price_requires_override_permission_and_reason(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->salesFixture();

        // missing reason
        $this->postJson('/api/v1/sales-orders', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 90]],
        ])->assertStatus(422);

        // with reason works for owner (has permission)
        $order = $this->postJson('/api/v1/sales-orders', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 90, 'price_override_reason' => 'Manager approved']],
        ])->assertCreated()->json('data');

        $this->assertEquals('Manager approved', $order['items'][0]['price_override_reason']);
        $this->assertEquals(80.0, (float) $order['items'][0]['cost_snapshot']);
    }

    public function test_sales_order_status_transitions_follow_prd_lifecycle(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->salesFixture();

        $order = $this->postJson('/api/v1/sales-orders', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 150]],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'processing'])->assertOk()->assertJsonPath('data.status', 'processing');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'ready_for_delivery'])->assertOk()->assertJsonPath('data.status', 'ready_for_delivery');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'dispatched'])->assertOk()->assertJsonPath('data.status', 'dispatched');
        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'delivered'])->assertOk()->assertJsonPath('data.status', 'delivered');

        // invalid transition
        $this->postJson("/api/v1/sales-orders/{$order['id']}/status", ['status' => 'processing'])->assertStatus(422);
    }

    public function test_quotation_below_min_price_requires_override_permission_and_reason(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant] = $this->salesFixture();

        $this->postJson('/api/v1/quotations', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'quote_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 90]],
        ])->assertStatus(422);

        $this->postJson('/api/v1/quotations', [
            'customer_id' => $customer->id,
            'warehouse_id' => $location->warehouse_id,
            'quote_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 1, 'unit_price' => 90, 'price_override_reason' => 'Approved discount']],
        ])->assertCreated()->assertJsonPath('data.total', '90.00');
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

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => $stockQty, 'unit_cost' => 80]],
        ])->assertCreated()->json();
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
