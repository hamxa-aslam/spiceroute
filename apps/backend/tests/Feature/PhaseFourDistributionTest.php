<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseFourDistributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_multi_salesman_trip_loading_approval_moves_stock_and_settlement_locks_trip(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Chili', 'sku' => 'CH-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CH-1-1', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        $supplier = Supplier::query()->create(['name' => 'Sup', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $whLocation = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 20, 'unit_cost' => 50]],
        ])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $whLocation->id])->assertOk();

        $emp1 = Employee::query()->create(['employee_no' => 'E1', 'name' => 'Salesman 1', 'is_active' => true]);
        $emp2 = Employee::query()->create(['employee_no' => 'E2', 'name' => 'Salesman 2', 'is_active' => true]);
        $vehicle = Vehicle::query()->create(['registration_no' => 'ABC-123', 'name' => 'Van 1', 'is_active' => true]);

        $trip = $this->postJson('/api/v1/trips', [
            'warehouse_id' => $warehouse->id,
            'vehicle_id' => $vehicle->id,
            'trip_date' => now()->toDateString(),
            'salesmen' => [
                ['employee_id' => $emp1->id, 'role' => 'lead'],
                ['employee_id' => $emp2->id, 'role' => 'salesman'],
            ],
        ])->assertCreated()->json('data');

        $this->assertCount(2, $trip['salesmen']);

        $sheet = $this->postJson('/api/v1/loading-sheets', [
            'trip_id' => $trip['id'],
            'warehouse_id' => $warehouse->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 50]],
        ])->assertCreated()->json('data');

        $this->postJson("/api/v1/loading-sheets/{$sheet['id']}/approve", [
            'from_location_id' => $whLocation->id,
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $whBalance = InventoryBalance::query()->where('stock_location_id', $whLocation->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(15.0, (float) $whBalance->quantity);

        $vehicleLocation = StockLocation::query()->where('vehicle_id', $vehicle->id)->where('type', 'vehicle')->first();
        $this->assertNotNull($vehicleLocation);
        $vehBalance = InventoryBalance::query()->where('stock_location_id', $vehicleLocation->id)->where('variant_id', $variant->id)->first();
        $this->assertEquals(5.0, (float) $vehBalance->quantity);

        // PRD §15: reconciliation must be recorded/verified before approval.
        $this->postJson("/api/v1/trips/{$trip['id']}/return-verifications", [
            'items' => [[
                'variant_id' => $variant->id,
                'loaded_qty' => 5,
                'sold_qty' => 5,
                'sellable_returned_qty' => 0,
                'damaged_returned_qty' => 0,
                'expired_returned_qty' => 0,
                'missing_qty' => 0,
            ]],
        ])->assertCreated();
        $this->postJson("/api/v1/trips/{$trip['id']}/return-verifications/verify", [])->assertOk();

        $this->postJson("/api/v1/trips/{$trip['id']}/settle", [
            'cash_collected' => 1000,
            'credit_sales' => 200,
            'sellable_returned' => 50,
            'damaged_returned' => 0,
            'expired_returned' => 0,
            'expenses_total' => 100,
            'variance' => 0,
        ])->assertOk();

        $this->postJson("/api/v1/trips/{$trip['id']}/settlement/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('trips', ['id' => $trip['id'], 'status' => 'settled']);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
