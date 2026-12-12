<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseTwoInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_atomic_purchase_receipt_creates_movements_and_updates_balance(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $warehouse, $location, $variant] = $this->baseStockFixture();

        $purchaseResponse = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 100],
            ],
        ])->assertCreated();

        $purchaseId = $purchaseResponse->json('id');

        $this->postJson("/api/v1/purchases/{$purchaseId}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk()->assertJsonPath('status', 'confirmed');

        $this->assertDatabaseHas('inventory_movements', [
            'reference_type' => Purchase::class,
            'reference_id' => $purchaseId,
            'movement_type' => 'purchase_receipt',
            'stock_location_id' => $location->id,
            'variant_id' => $variant->id,
        ]);

        $balance = InventoryBalance::query()
            ->where('stock_location_id', $location->id)
            ->where('variant_id', $variant->id)
            ->first();

        $this->assertNotNull($balance);
        $this->assertEquals(10.0, (float) $balance->quantity);
        $this->assertEquals(100.0, (float) $balance->average_cost);
    }

    public function test_oversell_prevention_rejects_negative_stock(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $warehouse, $location, $variant] = $this->baseStockFixture();
        $this->receiveStock($supplier, $warehouse, $location, $variant, 5, 100);

        $otherWarehouse = Warehouse::query()->create(['name' => 'WH2', 'code' => 'WH2', 'is_active' => true]);
        $otherLocation = StockLocation::query()->create([
            'warehouse_id' => $otherWarehouse->id,
            'type' => 'warehouse',
            'name' => 'WH2 Main',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/stock-transfers', [
            'from_location_id' => $location->id,
            'to_location_id' => $otherLocation->id,
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 100],
            ],
        ])->assertStatus(422);

        $balance = InventoryBalance::query()
            ->where('stock_location_id', $location->id)
            ->where('variant_id', $variant->id)
            ->first();
        $this->assertEquals(5.0, (float) $balance->quantity);
    }

    public function test_transfer_symmetry_creates_out_and_in_movements(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $warehouse, $location, $variant] = $this->baseStockFixture();
        $this->receiveStock($supplier, $warehouse, $location, $variant, 10, 50);

        $destWarehouse = Warehouse::query()->create(['name' => 'WH2', 'code' => 'WH2', 'is_active' => true]);
        $destLocation = StockLocation::query()->create([
            'warehouse_id' => $destWarehouse->id,
            'type' => 'warehouse',
            'name' => 'WH2 Main',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/stock-transfers', [
            'from_location_id' => $location->id,
            'to_location_id' => $destLocation->id,
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 4, 'unit_cost' => 50],
            ],
        ])->assertCreated();

        $transferId = $response->json('id');

        // Step 1 integrity: dispatch moves OUT only; destination receives on explicit receive.
        $movements = InventoryMovement::query()
            ->where('reference_type', StockTransfer::class)
            ->where('reference_id', $transferId)
            ->get();

        $this->assertCount(1, $movements);
        $this->assertEquals('transfer_out', $movements->first()->movement_type);
        $fromBalance = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $toBalance = InventoryBalance::query()->where('stock_location_id', $destLocation->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(6.0, (float) $fromBalance->quantity);
        $this->assertEquals(0.0, (float) ($toBalance->quantity ?? 0));

        $this->postJson('/api/v1/stock-transfers/'.$transferId.'/receive')->assertOk();

        $movements = InventoryMovement::query()
            ->where('reference_type', StockTransfer::class)
            ->where('reference_id', $transferId)
            ->get();
        $this->assertCount(2, $movements);
        $this->assertEquals(0.0, round((float) $movements->sum('quantity'), 3));

        $fromBalance = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $toBalance = InventoryBalance::query()->where('stock_location_id', $destLocation->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(6.0, (float) $fromBalance->quantity);
        $this->assertEquals(4.0, (float) $toBalance->quantity);
    }

    public function test_adjustment_is_audited_and_updates_balance(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $warehouse, $location, $variant] = $this->baseStockFixture();
        $this->receiveStock($supplier, $warehouse, $location, $variant, 10, 20);

        $this->postJson('/api/v1/stock-adjustments', [
            'location_id' => $location->id,
            'reason' => 'Damaged count correction',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => -2, 'unit_cost' => 20, 'reason' => 'Damaged'],
            ],
        ])->assertCreated();

        $balance = InventoryBalance::query()->where('stock_location_id', $location->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(8.0, (float) $balance->quantity);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'stock_adjustment.confirmed',
        ]);

        $movement = InventoryMovement::query()->where('movement_type', 'adjustment')->first();
        $this->assertNotNull($movement);
        $this->assertNotNull($movement->reference_type);
        $this->assertNotNull($movement->reference_id);
        $this->assertEquals('Damaged', $movement->reason);
    }

    public function test_inventory_authorization_is_enforced(): void
    {
        $salesman = $this->userWithRole(Role::SALESMAN);
        Sanctum::actingAs($salesman);

        $this->getJson('/api/v1/inventory/balances')->assertForbidden();
        $this->postJson('/api/v1/stock-transfers', [])->assertForbidden();
        $this->postJson('/api/v1/stock-adjustments', [])->assertForbidden();
    }

    public function test_supplier_payable_balance_is_ledger_derived_bd011(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $warehouse, $location, $variant] = $this->baseStockFixture(500);

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_cost' => 100]],
        ])->assertCreated()->json();

        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk();

        $paymentMethodId = PaymentMethod::query()->where('slug', 'cash')->value('id');

        $this->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier->id,
            'purchase_id' => $purchase['id'],
            'payment_method_id' => $paymentMethodId,
            'amount' => 150,
            'paid_at' => now()->toISOString(),
        ])->assertCreated();

        $supplierResponse = $this->getJson("/api/v1/suppliers/{$supplier->id}")->assertOk();
        // opening 500 + purchase 200 - payments 150 = 550
        $this->assertEquals(550.0, (float) $supplierResponse->json('data.outstanding_balance'));
    }

    /**
     * @return array{0: Supplier, 1: Warehouse, 2: StockLocation, 3: ProductVariant}
     */
    private function baseStockFixture(float $openingBalance = 0): array
    {
        $unit = Unit::query()->create(['name' => 'Kilogram', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create([
            'base_unit_id' => $unit->id,
            'name' => 'Red Chili',
            'sku' => 'SKU-CHILI-1',
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '1kg',
            'sku' => 'SKU-CHILI-1-1KG',
            'pack_size' => 1,
            'stock_unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Supplier A',
            'opening_balance' => $openingBalance,
            'is_active' => true,
        ]);
        $warehouse = Warehouse::query()->create(['name' => 'Main WH', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create([
            'warehouse_id' => $warehouse->id,
            'type' => 'warehouse',
            'name' => 'Main WH - Main',
            'is_active' => true,
        ]);

        return [$supplier, $warehouse, $location, $variant];
    }

    private function receiveStock(Supplier $supplier, Warehouse $warehouse, StockLocation $location, ProductVariant $variant, float $qty, float $cost): void
    {
        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => $qty, 'unit_cost' => $cost]],
        ])->assertCreated()->json();

        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", [
            'stock_location_id' => $location->id,
        ])->assertOk();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
