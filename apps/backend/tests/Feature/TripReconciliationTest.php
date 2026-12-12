<?php

namespace Tests\Feature;

use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\TripExpense;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TripReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_reconciliation_is_computed_from_actual_transactions_and_blocks_unresolved_discrepancy(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $ctx = $this->makeTripWithLoadedStock($owner);
        $trip = $ctx['trip'];
        $variant = $ctx['variant'];
        $customer = Customer::query()->create(['name' => 'Cust', 'is_active' => true]);
        $salesman = $ctx['salesman'];

        $invoice = SalesInvoice::query()->create([
            'invoice_no' => 'INV-TRIP-1',
            'customer_id' => $customer->id,
            'warehouse_id' => $ctx['warehouse']->id,
            'stock_location_id' => $ctx['whLocation']->id,
            'trip_id' => $trip->id,
            'salesman_id' => $salesman->id,
            'invoice_date' => now()->toDateString(),
            'subtotal' => 200,
            'discount' => 0,
            'total' => 200,
            'paid_amount' => 120,
            'balance' => 80,
            'payment_status' => 'partial',
            'delivery_status' => 'delivered',
            'status' => 'confirmed',
        ]);
        SalesInvoiceItem::query()->create([
            'sales_invoice_id' => $invoice->id,
            'variant_id' => $variant->id,
            'product_name_snapshot' => 'Chili / 1kg',
            'quantity' => 2,
            'unit_price' => 100,
            'cost_snapshot' => 50,
            'discount' => 0,
            'line_total' => 200,
        ]);
        TripExpense::query()->create(['trip_id' => $trip->id, 'category' => 'Fuel', 'amount' => 30, 'status' => 'recorded']);
        $rule = CommissionRule::query()->create(['scope' => 'global', 'rate_type' => 'percent', 'rate' => 5, 'effective_from' => now()->subDay(), 'is_active' => true]);
        Commission::query()->create([
            'employee_id' => $salesman->id,
            'sales_invoice_id' => $invoice->id,
            'commission_rule_id' => $rule->id,
            'base_amount' => 200,
            'commission_amount' => 10,
            'status' => 'earned',
            'earned_at' => now(),
        ]);

        // Record verification (missing = 1).
        $this->postJson("/api/v1/trips/{$trip->id}/return-verifications", [
            'items' => [[
                'variant_id' => $variant->id,
                'loaded_qty' => 5,
                'sold_qty' => 2,
                'sellable_returned_qty' => 1,
                'damaged_returned_qty' => 1,
                'expired_returned_qty' => 0,
                'missing_qty' => 1,
            ]],
        ])->assertCreated();
        $damagedLocation = \App\Models\StockLocation::query()->create(['warehouse_id' => $ctx['warehouse']->id, 'type' => 'damaged', 'name' => 'Damaged', 'is_active' => true]);
        $this->postJson("/api/v1/trips/{$trip->id}/return-verifications/verify", [
            'sellable_location_id' => $ctx['whLocation']->id,
            'non_sellable_location_id' => $damagedLocation->id,
        ])->assertOk();

        $recon = $this->getJson("/api/v1/trips/{$trip->id}/reconciliation")->assertOk()->json('data');
        $this->assertEquals(5.0, (float) $recon['stock']['loaded_qty']);
        $this->assertEquals(2.0, (float) $recon['stock']['sold_qty']);
        $this->assertEquals(1.0, (float) $recon['stock']['missing_qty']); // auto-calculated: 5-2-1-1-0=1
        $this->assertEquals(0.0, (float) $recon['stock']['difference_qty']);
        $this->assertTrue($recon['stock']['is_reconciled']);

        $this->assertEquals(200.0, (float) $recon['financial']['total_sales']);
        $this->assertEquals(120.0, (float) $recon['financial']['cash_collected']);
        $this->assertEquals(80.0, (float) $recon['financial']['credit_sales']);
        $this->assertEquals(30.0, (float) $recon['financial']['expenses_total']);
        $this->assertEquals(100.0, (float) $recon['financial']['cost_of_goods_sold']);
        $this->assertEquals(100.0, (float) $recon['financial']['gross_profit']);
        $this->assertEquals(70.0, (float) $recon['financial']['trip_contribution']);
        $this->assertEquals(10.0, (float) $recon['financial']['commission_payable']);

        // settle stores computed snapshot (manual inputs ignored by backend)
        $settle = $this->postJson("/api/v1/trips/{$trip->id}/settle", ['cash_collected' => 999, 'credit_sales' => 999, 'expenses_total' => 999, 'variance' => 999])
            ->assertOk();
        $this->assertEquals(120.0, (float) $settle->json('data.cash_collected'));
        $this->assertEquals(80.0, (float) $settle->json('data.credit_sales'));
        $this->assertEquals(30.0, (float) $settle->json('data.expenses_total'));
        $this->assertEquals(0.0, (float) $settle->json('data.variance'));

        $this->postJson("/api/v1/trips/{$trip->id}/settlement/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_approval_is_blocked_when_stock_discrepancy_remains(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        $ctx = $this->makeTripWithLoadedStock($owner);
        $trip = $ctx['trip'];

        // No verification rows at all.
        $this->postJson("/api/v1/trips/{$trip->id}/settle", [])->assertOk();
        $this->postJson("/api/v1/trips/{$trip->id}/settlement/approve")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['settlement']);

        $this->assertDatabaseHas('trips', ['id' => $trip->id, 'status' => 'returned']);
    }

    /**
     * @return array<string, mixed>
     */
    private function makeTripWithLoadedStock(User $owner): array
    {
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

        $salesman = Employee::query()->create(['employee_no' => 'E1', 'name' => 'Salesman 1', 'is_active' => true]);
        $vehicle = Vehicle::query()->create(['registration_no' => 'ABC-123', 'name' => 'Van 1', 'is_active' => true]);
        $trip = Trip::query()->create([
            'trip_no' => 'TRIP-1',
            'warehouse_id' => $warehouse->id,
            'vehicle_id' => $vehicle->id,
            'trip_date' => now()->toDateString(),
            'status' => 'planned',
            'created_by' => $owner->id,
        ]);
        $trip->salesmen()->create(['employee_id' => $salesman->id, 'role' => 'lead']);

        $sheet = $this->postJson('/api/v1/loading-sheets', [
            'trip_id' => $trip->id,
            'warehouse_id' => $warehouse->id,
            'items' => [['variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 50]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/loading-sheets/{$sheet['id']}/approve", ['from_location_id' => $whLocation->id])->assertOk();

        return compact('trip', 'variant', 'warehouse', 'whLocation', 'salesman', 'vehicle');
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}

