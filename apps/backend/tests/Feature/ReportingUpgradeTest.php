<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\InventoryMovement;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockLocation;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Models\TripSalesman;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Covers the PRD §16 reporting upgrade: filters, breakdown dimensions,
 * discount/credit reports, inventory expiry/discrepancy, commissions, trip
 * profitability, filter options and filtered exports.
 */
class ReportingUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Unit $unit;

    private Product $product;

    private ProductVariant $variant;

    private Warehouse $warehouse;

    private StockLocation $location;

    private Customer $retail;

    private Customer $distributor;

    private Employee $salesman;

    private Trip $trip;

    private SalesInvoice $todayInvoice;

    private SalesInvoice $lastMonthInvoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);

        $this->owner = User::factory()->create();
        $this->owner->assignRole(Role::OWNER);
        Sanctum::actingAs($this->owner);

        $this->unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $category = Category::query()->create(['name' => 'Spices', 'slug' => 'spices', 'is_active' => true]);
        $this->product = Product::query()->create([
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'name' => 'Cumin',
            'sku' => 'CUM-1',
            'is_active' => true,
        ]);
        $this->variant = ProductVariant::query()->create([
            'product_id' => $this->product->id,
            'name' => '1kg',
            'sku' => 'CUM-1-1',
            'pack_size' => 1,
            'stock_unit_id' => $this->unit->id,
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $this->location = StockLocation::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => 'warehouse',
            'name' => 'Main Store',
            'is_active' => true,
        ]);
        $this->retail = Customer::query()->create(['name' => 'Retail One', 'is_distributor' => false, 'is_active' => true]);
        $this->distributor = Customer::query()->create(['name' => 'Distributor One', 'is_distributor' => true, 'is_active' => true]);
        $this->salesman = Employee::query()->create(['employee_no' => 'E-1', 'name' => 'Salesman A', 'is_active' => true]);
        $this->trip = Trip::query()->create([
            'trip_no' => 'TRIP-1',
            'warehouse_id' => $this->warehouse->id,
            'trip_date' => now()->toDateString(),
            'status' => 'planned',
            'created_by' => $this->owner->id,
        ]);

        $this->todayInvoice = SalesInvoice::query()->create([
            'invoice_no' => 'INV-TODAY',
            'customer_id' => $this->retail->id,
            'warehouse_id' => $this->warehouse->id,
            'stock_location_id' => $this->location->id,
            'trip_id' => $this->trip->id,
            'salesman_id' => $this->salesman->id,
            'invoice_date' => now()->toDateString(),
            'subtotal' => 200,
            'discount' => 20,
            'total' => 180,
            'paid_amount' => 80,
            'balance' => 100,
            'payment_status' => 'partial',
            'delivery_status' => 'delivered',
            'status' => 'confirmed',
        ]);
        SalesInvoiceItem::query()->create([
            'sales_invoice_id' => $this->todayInvoice->id,
            'variant_id' => $this->variant->id,
            'product_name_snapshot' => 'Cumin / 1kg',
            'quantity' => 2,
            'unit_price' => 100,
            'cost_snapshot' => 50,
            'discount' => 20,
            'line_total' => 180,
        ]);

        $this->lastMonthInvoice = SalesInvoice::query()->create([
            'invoice_no' => 'INV-LAST',
            'customer_id' => $this->distributor->id,
            'warehouse_id' => $this->warehouse->id,
            'stock_location_id' => $this->location->id,
            'invoice_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'subtotal' => 300,
            'discount' => 0,
            'total' => 300,
            'paid_amount' => 300,
            'balance' => 0,
            'payment_status' => 'paid',
            'delivery_status' => 'delivered',
            'status' => 'confirmed',
        ]);
        SalesInvoiceItem::query()->create([
            'sales_invoice_id' => $this->lastMonthInvoice->id,
            'variant_id' => $this->variant->id,
            'product_name_snapshot' => 'Cumin / 1kg',
            'quantity' => 3,
            'unit_price' => 100,
            'cost_snapshot' => 50,
            'discount' => 0,
            'line_total' => 300,
        ]);

        // Draft invoice must never appear in confirmed-sales reports.
        SalesInvoice::query()->create([
            'invoice_no' => 'INV-DRAFT',
            'customer_id' => $this->retail->id,
            'warehouse_id' => $this->warehouse->id,
            'invoice_date' => now()->toDateString(),
            'subtotal' => 999,
            'discount' => 0,
            'total' => 999,
            'paid_amount' => 0,
            'balance' => 999,
            'payment_status' => 'unpaid',
            'status' => 'draft',
        ]);
    }

    public function test_expense_summary_report_groups_and_filters(): void
    {
        $cash = \App\Models\Account::query()->create(['code' => '1000', 'name' => 'Cash', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $expenseAccount = \App\Models\Account::query()->create(['code' => '5000', 'name' => 'Operating Expense', 'type' => 'expense', 'is_system' => false, 'is_active' => true]);

        Expense::query()->create([
            'expense_no' => 'EXP-1', 'account_id' => $expenseAccount->id, 'paid_from_account_id' => $cash->id,
            'category' => 'Utilities', 'amount' => 100, 'expense_date' => now()->toDateString(), 'status' => 'approved',
        ]);
        Expense::query()->create([
            'expense_no' => 'EXP-2', 'account_id' => $expenseAccount->id, 'paid_from_account_id' => $cash->id,
            'category' => 'Utilities', 'amount' => 50, 'expense_date' => now()->toDateString(), 'status' => 'paid',
        ]);
        Expense::query()->create([
            'expense_no' => 'EXP-3', 'account_id' => $expenseAccount->id, 'paid_from_account_id' => $cash->id,
            'category' => 'Fuel', 'amount' => 25, 'expense_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'status' => 'approved',
        ]);
        // Draft expense must never appear in the summary.
        Expense::query()->create([
            'expense_no' => 'EXP-4', 'account_id' => $expenseAccount->id, 'paid_from_account_id' => $cash->id,
            'category' => 'Utilities', 'amount' => 999, 'expense_date' => now()->toDateString(), 'status' => 'draft',
        ]);

        $byCategory = $this->getJson('/api/v1/reports/expenses')->assertOk()->json('data');
        $this->assertSame('category', $byCategory['group_by']);
        $this->assertSame(3, $byCategory['expense_count']);
        $this->assertEquals(175.0, (float) $byCategory['total_amount']);
        $utilities = collect($byCategory['rows'])->firstWhere('label', 'Utilities');
        $this->assertEquals(150.0, (float) $utilities['amount']);
        $this->assertSame(2, $utilities['expense_count']);

        $byMonth = $this->getJson('/api/v1/reports/expenses?group_by=month')->assertOk()->json('data');
        $this->assertSame('month', $byMonth['group_by']);
        $this->assertCount(2, $byMonth['rows']);

        $filtered = $this->getJson('/api/v1/reports/expenses?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()->json('data');
        $this->assertSame(2, $filtered['expense_count']);
        $this->assertEquals(150.0, (float) $filtered['total_amount']);

        $byCategoryFilter = $this->getJson('/api/v1/reports/expenses?category=Fuel')->assertOk()->json('data');
        $this->assertSame(1, $byCategoryFilter['expense_count']);

        $this->get('/api/v1/reports/expenses/export')->assertOk();
    }

    public function test_sales_report_applies_filters_and_credit_discount_totals(): void
    {
        $all = $this->getJson('/api/v1/reports/sales')->assertOk()->json('data');
        $this->assertSame(2, $all['invoice_count']);
        $this->assertEquals(480.0, (float) $all['total']);
        $this->assertEquals(20.0, (float) $all['discount_total']);
        $this->assertEquals(100.0, (float) $all['credit_sales_total']);

        $filtered = $this->getJson('/api/v1/reports/sales?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()->json('data');
        $this->assertSame(1, $filtered['invoice_count']);
        $this->assertEquals(180.0, (float) $filtered['total']);

        $byCustomer = $this->getJson('/api/v1/reports/sales?customer_id='.$this->distributor->id)
            ->assertOk()->json('data');
        $this->assertSame(1, $byCustomer['invoice_count']);
        $this->assertEquals(300.0, (float) $byCustomer['total']);

        $bySalesman = $this->getJson('/api/v1/reports/sales?salesman_id='.$this->salesman->id)
            ->assertOk()->json('data');
        $this->assertSame(1, $bySalesman['invoice_count']);

        $byTrip = $this->getJson('/api/v1/reports/sales?trip_id='.$this->trip->id)
            ->assertOk()->json('data');
        $this->assertSame(1, $byTrip['invoice_count']);
    }

    public function test_sales_breakdown_supports_all_dimensions(): void
    {
        $expected = [
            'product' => 'Cumin',
            'category' => 'Spices',
            'variant' => 'Cumin / 1kg',
            'customer' => null,
            'salesman' => null,
            'trip' => null,
            'warehouse' => 'Main',
            'distributor' => null,
            'week' => null,
        ];

        foreach (array_keys($expected) as $dimension) {
            $data = $this->getJson('/api/v1/reports/sales-breakdown?dimension='.$dimension)
                ->assertOk()->json('data');
            $this->assertSame($dimension, $data['dimension']);
            $this->assertNotEmpty($data['rows'], "No rows for {$dimension}");
            $this->assertEquals(480.0, (float) $data['total_revenue'], "Revenue mismatch for {$dimension}");

            if ($expected[$dimension] !== null) {
                $this->assertContains($expected[$dimension], array_column($data['rows'], 'label'));
            }
        }

        $customer = $this->getJson('/api/v1/reports/sales-breakdown?dimension=customer')->assertOk()->json('data.rows');
        $this->assertCount(2, $customer);

        $distributor = $this->getJson('/api/v1/reports/sales-breakdown?dimension=distributor')->assertOk()->json('data.rows');
        $this->assertEqualsCanonicalizing(['Distributor', 'Retail'], array_column($distributor, 'label'));

        $salesman = $this->getJson('/api/v1/reports/sales-breakdown?dimension=salesman')->assertOk()->json('data.rows');
        $this->assertEqualsCanonicalizing(['Salesman A', 'Unassigned'], array_column($salesman, 'label'));

        $trip = $this->getJson('/api/v1/reports/sales-breakdown?dimension=trip')->assertOk()->json('data.rows');
        $this->assertEqualsCanonicalizing(['TRIP-1', 'Unassigned'], array_column($trip, 'label'));

        $day = $this->getJson('/api/v1/reports/sales-breakdown?dimension=day')->assertOk()->json('data');
        $this->assertCount(2, $day['rows']);

        $month = $this->getJson('/api/v1/reports/sales-breakdown?dimension=month')->assertOk()->json('data');
        $this->assertCount(2, $month['rows']);

        $this->getJson('/api/v1/reports/sales-breakdown?dimension=nope')->assertStatus(422);

        // Filters propagate through item-dimension breakdowns.
        $filtered = $this->getJson('/api/v1/reports/sales-breakdown?dimension=product&customer_id='.$this->retail->id)
            ->assertOk()->json('data');
        $this->assertEquals(180.0, (float) $filtered['total_revenue']);
    }

    public function test_discount_credit_sales_and_filter_options(): void
    {
        $discounts = $this->getJson('/api/v1/reports/discounts')->assertOk()->json('data');
        $this->assertSame(1, $discounts['invoice_count']);
        $this->assertEquals(20.0, (float) $discounts['total_discount']);
        $this->assertSame('INV-TODAY', $discounts['rows'][0]['invoice_no']);

        $credit = $this->getJson('/api/v1/reports/credit-sales')->assertOk()->json('data');
        $this->assertSame(1, $credit['invoice_count']);
        $this->assertEquals(100.0, (float) $credit['total_outstanding']);
        $this->assertSame('INV-TODAY', $credit['rows'][0]['invoice_no']);

        $options = $this->getJson('/api/v1/reports/filter-options')->assertOk()->json('data');
        foreach (['customers', 'salesmen', 'warehouses', 'products', 'categories', 'trips', 'vehicles'] as $key) {
            $this->assertArrayHasKey($key, $options);
        }
        $this->assertContains('Cumin', array_column($options['products'], 'name'));
        $this->assertContains('Spices', array_column($options['categories'], 'name'));
    }

    public function test_inventory_expiry_and_discrepancy_reports(): void
    {
        InventoryMovement::query()->create([
            'stock_location_id' => $this->location->id,
            'variant_id' => $this->variant->id,
            'quantity' => 10,
            'unit_cost' => 50,
            'movement_type' => 'purchase',
            'batch_no' => 'B-NEAR',
            'expiry_date' => now()->addDays(5)->toDateString(),
            'occurred_at' => now(),
        ]);
        InventoryMovement::query()->create([
            'stock_location_id' => $this->location->id,
            'variant_id' => $this->variant->id,
            'quantity' => 4,
            'unit_cost' => 50,
            'movement_type' => 'purchase',
            'batch_no' => 'B-EXPIRED',
            'expiry_date' => now()->subDays(3)->toDateString(),
            'occurred_at' => now(),
        ]);
        // A batch far beyond the 30-day horizon must be excluded.
        InventoryMovement::query()->create([
            'stock_location_id' => $this->location->id,
            'variant_id' => $this->variant->id,
            'quantity' => 7,
            'unit_cost' => 50,
            'movement_type' => 'purchase',
            'batch_no' => 'B-LATER',
            'expiry_date' => now()->addDays(90)->toDateString(),
            'occurred_at' => now(),
        ]);

        $expiry = $this->getJson('/api/v1/reports/inventory-expiry')->assertOk()->json('data');
        $this->assertSame(1, $expiry['expired_count']);
        $this->assertSame(1, $expiry['near_expiry_count']);
        $this->assertEquals(14.0, (float) $expiry['total_quantity']);
        $this->assertNotContains('B-LATER', array_column($expiry['rows'], 'batch_no'));

        $adjustment = StockAdjustment::query()->create([
            'location_id' => $this->location->id,
            'reference_no' => 'ADJ-1',
            'reason' => 'Stock count variance',
            'status' => 'confirmed',
            'adjusted_at' => now(),
        ]);
        StockAdjustmentItem::query()->create(['stock_adjustment_id' => $adjustment->id, 'variant_id' => $this->variant->id, 'quantity' => 5, 'unit_cost' => 50]);
        StockAdjustmentItem::query()->create(['stock_adjustment_id' => $adjustment->id, 'variant_id' => $this->variant->id, 'quantity' => -2, 'unit_cost' => 50]);

        $discrepancies = $this->getJson('/api/v1/reports/inventory-discrepancies')->assertOk()->json('data');
        $this->assertSame(1, $discrepancies['adjustment_count']);
        $this->assertEquals(3.0, (float) $discrepancies['total_adjusted_quantity']);
        $this->assertSame('ADJ-1', $discrepancies['rows'][0]['reference_no']);
    }

    public function test_commission_and_trip_profitability_reports(): void
    {
        $vehicle = Vehicle::query()->create(['registration_no' => 'LEB-1234', 'name' => 'Van 1', 'is_active' => true]);
        $this->trip->update(['vehicle_id' => $vehicle->id]);
        TripSalesman::query()->create(['trip_id' => $this->trip->id, 'employee_id' => $this->salesman->id, 'role' => 'salesman']);

        $rule = CommissionRule::query()->create([
            'scope' => 'global',
            'rate_type' => 'percent',
            'rate' => 5,
            'effective_from' => now()->subYear(),
            'is_active' => true,
        ]);
        Commission::query()->create([
            'employee_id' => $this->salesman->id,
            'sales_invoice_id' => $this->todayInvoice->id,
            'commission_rule_id' => $rule->id,
            'base_amount' => 180,
            'commission_amount' => 9,
            'status' => 'earned',
            'earned_at' => now(),
        ]);

        $commissions = $this->getJson('/api/v1/reports/commissions')->assertOk()->json('data');
        $this->assertEquals(9.0, (float) $commissions['total_commission']);
        $this->assertEquals(9.0, (float) $commissions['pending_commission']);
        $this->assertEquals(0.0, (float) $commissions['paid_commission']);
        $this->assertSame('Salesman A', $commissions['rows'][0]['employee']);

        $employees = $this->getJson('/api/v1/reports/employees')->assertOk()->json('data');
        $employeeRow = collect($employees)->firstWhere('employee_id', $this->salesman->id);
        $this->assertEquals(9.0, (float) $employeeRow['commission_earned']);
        $this->assertEquals(0.0, (float) $employeeRow['commission_paid']);
        $this->assertEquals(1, $employeeRow['sales_rank']);

        TripExpense::query()->create(['trip_id' => $this->trip->id, 'category' => 'fuel', 'amount' => 30, 'status' => 'recorded']);
        TripExpense::query()->create(['trip_id' => $this->trip->id, 'category' => 'toll', 'amount' => 10, 'status' => 'recorded']);

        $trip = $this->getJson('/api/v1/reports/trip-profitability')->assertOk()->json('data');
        $this->assertEquals(180.0, (float) $trip['total_sales']);
        $this->assertEquals(100.0, (float) $trip['total_cogs']);
        $this->assertEquals(40.0, (float) $trip['total_expenses']);
        $this->assertEquals(30.0, (float) $trip['total_fuel']);
        // sales (180) - cogs (100) - expenses (40) = 40
        $this->assertEquals(40.0, (float) $trip['total_gross_profit']);
        $this->assertSame('TRIP-1', $trip['rows'][0]['trip_no']);
        $this->assertSame('Van 1', $trip['rows'][0]['vehicle']);
        $this->assertSame('Salesman A', $trip['rows'][0]['salesmen']);

        // Trips by vehicle and by salesman filters.
        $this->assertCount(1, $this->getJson('/api/v1/reports/trip-profitability?vehicle_id='.$vehicle->id)->assertOk()->json('data.rows'));
        $this->assertCount(1, $this->getJson('/api/v1/reports/trip-profitability?salesman_id='.$this->salesman->id)->assertOk()->json('data.rows'));
        $this->assertCount(0, $this->getJson('/api/v1/reports/trip-profitability?vehicle_id=999999')->assertOk()->json('data.rows'));
    }

    public function test_stock_by_vehicle_and_damaged_stock_reports(): void
    {
        $vehicle = Vehicle::query()->create(['registration_no' => 'LEB-99', 'name' => 'Truck 9', 'is_active' => true]);
        $vehicleLocation = StockLocation::query()->create([
            'vehicle_id' => $vehicle->id,
            'type' => 'vehicle',
            'name' => 'Truck 9 stock',
            'is_active' => true,
        ]);
        $damagedLocation = StockLocation::query()->create([
            'warehouse_id' => $this->warehouse->id,
            'type' => 'damaged',
            'name' => 'Damaged hold',
            'is_active' => true,
        ]);

        InventoryBalance::query()->create([
            'stock_location_id' => $vehicleLocation->id,
            'variant_id' => $this->variant->id,
            'quantity' => 5,
            'average_cost' => 40,
        ]);
        InventoryBalance::query()->create([
            'stock_location_id' => $damagedLocation->id,
            'variant_id' => $this->variant->id,
            'quantity' => 2,
            'average_cost' => 25,
        ]);
        // Warehouse stock must not leak into either report.
        InventoryBalance::query()->create([
            'stock_location_id' => $this->location->id,
            'variant_id' => $this->variant->id,
            'quantity' => 100,
            'average_cost' => 10,
        ]);

        $byVehicle = $this->getJson('/api/v1/reports/inventory-by-vehicle')->assertOk()->json('data');
        $this->assertCount(1, $byVehicle['rows']);
        $this->assertSame('Truck 9', $byVehicle['rows'][0]['vehicle']);
        $this->assertEquals(5.0, (float) $byVehicle['rows'][0]['quantity']);
        $this->assertEquals(200.0, (float) $byVehicle['total_value']);

        $damaged = $this->getJson('/api/v1/reports/damaged-stock')->assertOk()->json('data');
        $this->assertCount(1, $damaged['rows']);
        $this->assertSame('Damaged hold', $damaged['rows'][0]['location']);
        $this->assertEquals(2.0, (float) $damaged['rows'][0]['quantity']);
        $this->assertEquals(50.0, (float) $damaged['total_value']);

        $byWarehouse = $this->getJson('/api/v1/reports/damaged-stock?warehouse_id='.$this->warehouse->id)->assertOk()->json('data');
        $this->assertCount(1, $byWarehouse['rows']);
        $otherWarehouse = $this->getJson('/api/v1/reports/damaged-stock?warehouse_id=999999')->assertOk()->json('data');
        $this->assertCount(0, $otherWarehouse['rows']);
    }

    public function test_new_reports_are_exportable_and_permission_guarded(): void
    {
        foreach ([
            'sales-breakdown/export?dimension=product',
            'discounts/export',
            'credit-sales/export',
            'inventory-expiry/export',
            'inventory-discrepancies/export',
            'inventory-by-vehicle/export',
            'damaged-stock/export',
            'commissions/export',
            'trip-profitability/export',
            'sales/export?from='.now()->toDateString(),
        ] as $path) {
            $response = $this->get('/api/v1/reports/'.$path);
            $response->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        }

        $noPerms = User::factory()->create();
        Sanctum::actingAs($noPerms);
        $this->getJson('/api/v1/reports/sales-breakdown')->assertForbidden();
        $this->getJson('/api/v1/reports/filter-options')->assertForbidden();
        $this->get('/api/v1/reports/sales/export')->assertForbidden();
    }

    public function test_future_and_expired_date_filter_math_is_stable(): void
    {
        // Sanity check the near-expiry window boundary used by the report.
        $this->assertTrue(Carbon::parse(now()->addDays(30)->toDateString())->isFuture());
        $this->assertTrue(Carbon::parse(now()->subDay()->toDateString())->isPast());
    }
}
