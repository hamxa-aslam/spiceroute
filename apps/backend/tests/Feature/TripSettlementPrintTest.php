<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Trip;
use App\Models\LoadingSheet;
use App\Models\LoadingSheetItem;
use App\Models\TripSettlement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripSettlementPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_trip_settlement_print_renders_for_authorized_user(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(Role::OWNER);
        Sanctum::actingAs($user);

        $warehouse = Warehouse::query()->create(['code' => 'WH1', 'name' => 'WH1', 'is_active' => true]);
        StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main']);
        $vehicle = Vehicle::query()->create(['registration_no' => 'ABC-123', 'name' => 'Van 1', 'is_active' => true]);
        $salesman = Employee::query()->create(['employee_no' => 'E1', 'name' => 'Salesman 1', 'is_active' => true]);
        $trip = Trip::query()->create([
            'trip_no' => 'TRIP-PRINT-1',
            'warehouse_id' => $warehouse->id,
            'vehicle_id' => $vehicle->id,
            'trip_date' => now()->toDateString(),
            'status' => 'planned',
            'created_by' => $user->id,
        ]);
        $trip->salesmen()->create(['employee_id' => $salesman->id, 'role' => 'lead']);

        $unit = Unit::query()->create(['name' => 'Kilogram', 'symbol' => 'kg']);
        $product = Product::query()->create(['sku' => 'P-CHILI', 'name' => 'Chili', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CH-1', 'sell_unit_id' => $unit->id, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        $sheet = LoadingSheet::query()->create(['loading_no' => 'LS-1', 'trip_id' => $trip->id, 'warehouse_id' => $warehouse->id, 'status' => 'approved', 'created_by' => $user->id]);
        LoadingSheetItem::query()->create(['loading_sheet_id' => $sheet->id, 'variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 10]);
        TripSettlement::query()->create([
            'trip_id' => $trip->id,
            'status' => 'draft',
            'cash_collected' => 100,
            'credit_sales' => 20,
            'expenses_total' => 10,
            'stock_value_issued' => 50,
            'stock_value_returned' => 0,
            'variance' => 20,
        ]);

        $response = $this->get('/api/v1/print/trip-settlements/' . $trip->id);
        $response->assertOk();
        $response->assertSee('Trip Settlement Statement');
        $response->assertSee('TRIP-PRINT-1');
        $response->assertSee('Stock Reconciliation');
        $response->assertSee('Financial Summary');
        $response->assertSee('Salesman 1');
    }
}

