<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockLocation;
use App\Models\Trip;
use App\Models\TripSettlement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_returns_stock_movements_and_settlement_history_reports(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(Role::OWNER);
        Sanctum::actingAs($user);

        $customer = Customer::query()->create(['name' => 'Rpt Customer', 'type' => 'retail', 'is_active' => true]);
        $invoice = SalesInvoice::query()->create([
            'invoice_no' => 'INV-RPT-1',
            'customer_id' => $customer->id,
            'status' => 'confirmed',
            'invoice_date' => now()->toDateString(),
            'subtotal' => 100,
            'discount_total' => 0,
            'total' => 100,
            'paid_amount' => 0,
        ]);
        SalesReturn::query()->create([
            'return_no' => 'SR-RPT-1',
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'reason' => 'Damaged',
            'total' => 25,
            'status' => 'confirmed',
            'returned_at' => now(),
        ]);

        $warehouse = Warehouse::query()->create(['name' => 'Main WH', 'code' => 'MWH', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'name' => 'Main', 'type' => 'warehouse', 'is_active' => true]);
        $category = Category::query()->create(['name' => 'Spices', 'slug' => 'spices', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['category_id' => $category->id, 'base_unit_id' => $unit->id, 'name' => 'Pepper', 'sku' => 'PEP-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'PEP-1-1KG', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        InventoryMovement::query()->create([
            'stock_location_id' => $location->id,
            'variant_id' => $variant->id,
            'quantity' => 10,
            'unit_cost' => 5,
            'movement_type' => 'purchase_in',
            'reference_type' => 'purchase',
            'reference_id' => 1,
            'occurred_at' => now(),
            'reason' => 'test',
        ]);

        $trip = Trip::query()->create(['trip_no' => 'TRIP-RPT-1', 'warehouse_id' => $warehouse->id, 'status' => 'settled', 'trip_date' => now()->toDateString()]);
        TripSettlement::query()->create([
            'trip_id' => $trip->id,
            'status' => 'approved',
            'cash_collected' => 100,
            'credit_sales' => 20,
            'sellable_returned' => 1,
            'damaged_returned' => 0,
            'expired_returned' => 0,
            'expenses_total' => 10,
            'variance' => 0,
            'settled_at' => now(),
        ]);

        $this->getJson('/api/v1/reports/sales-returns')->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('data.0.return_no', 'SR-RPT-1');

        $this->getJson('/api/v1/reports/stock-movements')->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('data.0.movement_type', 'purchase_in');

        $this->getJson('/api/v1/reports/settlement-history')->assertOk()
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('data.0.trip_no', 'TRIP-RPT-1');

        $this->get('/api/v1/reports/sales-returns/export')->assertOk();
        $this->get('/api/v1/reports/stock-movements/export')->assertOk();
        $this->get('/api/v1/reports/settlement-history/export')->assertOk();
    }

    public function test_low_stock_loading_and_trip_return_reports(): void
    {
        $this->seed(\Database\Seeders\RbacSeeder::class);
        $user = \App\Models\User::factory()->create();
        $user->assignRole(\App\Models\Role::OWNER);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $warehouse = \App\Models\Warehouse::query()->create(['name' => 'Main WH', 'code' => 'MWH2', 'is_active' => true]);
        $location = \App\Models\StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'name' => 'Main', 'type' => 'warehouse', 'is_active' => true]);
        $category = \App\Models\Category::query()->create(['name' => 'Spices2', 'slug' => 'spices2', 'is_active' => true]);
        $unit = \App\Models\Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = \App\Models\Product::query()->create(['category_id' => $category->id, 'base_unit_id' => $unit->id, 'name' => 'Chilli', 'sku' => 'CH-1', 'is_active' => true]);
        $variant = \App\Models\ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CH-1-1KG', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'reorder_level' => 10, 'is_active' => true]);
        \App\Models\InventoryBalance::query()->create(['stock_location_id' => $location->id, 'variant_id' => $variant->id, 'quantity' => 2, 'average_cost' => 5]);

        $trip = \App\Models\Trip::query()->create(['trip_no' => 'TRIP-RPT-2', 'warehouse_id' => $warehouse->id, 'status' => 'settled', 'trip_date' => now()->toDateString()]);
        $sheet = \App\Models\LoadingSheet::query()->create(['loading_no' => 'LS-RPT-1', 'trip_id' => $trip->id, 'warehouse_id' => $warehouse->id, 'status' => 'approved']);
        \App\Models\LoadingSheetItem::query()->create(['loading_sheet_id' => $sheet->id, 'variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 10, 'expected_selling_price' => 15]);
        \App\Models\TripReturnVerification::query()->create(['trip_id' => $trip->id, 'variant_id' => $variant->id, 'loaded_qty' => 5, 'sold_qty' => 3, 'sellable_returned_qty' => 1, 'damaged_returned_qty' => 1, 'expired_returned_qty' => 0, 'missing_qty' => 0, 'status' => 'verified']);

        $this->getJson('/api/v1/reports/low-stock')->assertOk()->assertJsonPath('summary.count', 1);
        $this->getJson('/api/v1/reports/inventory-by-warehouse?warehouse_id='.$warehouse->id)->assertOk()->assertJsonPath('summary.count', 1);
        $this->getJson('/api/v1/reports/loading-report?trip_id='.$trip->id)->assertOk()->assertJsonPath('summary.count', 1);
        $this->getJson('/api/v1/reports/trip-returns?trip_id='.$trip->id)->assertOk()->assertJsonPath('summary.count', 1);

        $this->get('/api/v1/reports/low-stock/export')->assertOk();
        $this->get('/api/v1/reports/inventory-by-warehouse/export')->assertOk();
        $this->get('/api/v1/reports/loading-report/export')->assertOk();
        $this->get('/api/v1/reports/trip-returns/export')->assertOk();
    }
}
