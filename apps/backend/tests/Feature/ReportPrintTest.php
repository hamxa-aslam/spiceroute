<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_generic_report_print_renders_html(): void
    {
        $this->seed(RbacSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(Role::OWNER);
        Sanctum::actingAs($user);

        $warehouse = Warehouse::query()->create(['code' => 'WH1', 'name' => 'Main WH', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main']);
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg']);
        $product = Product::query()->create(['sku' => 'P1', 'name' => 'Chili', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CH-1', 'sell_unit_id' => $unit->id, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        InventoryBalance::query()->create(['stock_location_id' => $location->id, 'variant_id' => $variant->id, 'quantity' => 5, 'average_cost' => 10]);

        $this->get('/api/v1/print/reports/inventory-by-warehouse?warehouse_id='.$warehouse->id)
            ->assertOk()
            ->assertSee('Inventory By Warehouse')
            ->assertSee('Main WH')
            ->assertSee('Chili');
    }
}
