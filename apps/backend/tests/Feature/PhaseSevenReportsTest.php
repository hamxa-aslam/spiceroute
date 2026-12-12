<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseSevenReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_dashboard_and_reports_reflect_real_ledger_data(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Cumin', 'sku' => 'CM-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CM-1-1', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        ProductPrice::query()->create(['variant_id' => $variant->id, 'cost_price' => 50, 'minimum_selling_price' => 80, 'standard_selling_price' => 100, 'effective_from' => now(), 'created_by' => null]);
        $supplier = Supplier::query()->create(['name' => 'Sup', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Cust', 'is_active' => true]);

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 50]],
        ])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $cashId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id, 'invoice_id' => $invoice['id'], 'payment_method_id' => $cashId,
            'amount' => 50, 'received_at' => now()->toISOString(),
        ])->assertCreated();

        $dashboard = $this->getJson('/api/v1/reports/dashboard')->assertOk()->json('data');
        $this->assertEquals(200.0, (float) $dashboard['sales_total']);
        $this->assertEquals(150.0, (float) $dashboard['receivables']);

        $receivables = $this->getJson('/api/v1/reports/receivables')->assertOk()->json('data');
        $this->assertEquals(150.0, (float) $receivables['total']);

        $payables = $this->getJson('/api/v1/reports/payables')->assertOk()->json('data');
        $this->assertEquals(500.0, (float) $payables['total']);

        $inventory = $this->getJson('/api/v1/reports/inventory')->assertOk()->json('data');
        $this->assertEquals(8.0, (float) $inventory['total_quantity']);
    }

    public function test_profitability_employee_trip_exports_and_notifications_work(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Pepper', 'sku' => 'PP-1', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'PP-1-1', 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        ProductPrice::query()->create(['variant_id' => $variant->id, 'cost_price' => 50, 'minimum_selling_price' => 80, 'standard_selling_price' => 100, 'effective_from' => now(), 'created_by' => null]);
        $supplier = Supplier::query()->create(['name' => 'Sup2', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'WH2', 'code' => 'WH2', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Cust2', 'is_active' => true]);
        $employee = Employee::query()->create(['employee_no' => 'E-1', 'name' => 'Salesman A', 'is_active' => true]);
        $trip = Trip::query()->create(['trip_no' => 'TRIP-T1', 'warehouse_id' => $warehouse->id, 'trip_date' => now()->toDateString(), 'status' => 'planned', 'created_by' => $owner->id]);

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 50]],
        ])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
        SalesInvoice::query()->where('id', $invoice['id'])->update(['salesman_id' => $employee->id, 'trip_id' => $trip->id]);

        $profit = $this->getJson('/api/v1/reports/profitability')->assertOk()->json('data');
        $this->assertEquals(200.0, (float) $profit['revenue']);
        $this->assertEquals(100.0, (float) $profit['cogs']);
        $this->assertEquals(100.0, (float) $profit['gross_profit']);

        $employees = $this->getJson('/api/v1/reports/employees')->assertOk()->json('data');
        $this->assertEquals(200.0, (float) collect($employees)->firstWhere('employee_id', $employee->id)['sales_total']);

        $trips = $this->getJson('/api/v1/reports/trips')->assertOk()->json('data');
        $this->assertEquals(200.0, (float) collect($trips)->firstWhere('trip_id', $trip->id)['sales_total']);

        $this->getJson('/api/v1/reports/profitability/export')->assertOk();
        $notifications = $this->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->assertNotEmpty($notifications);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
