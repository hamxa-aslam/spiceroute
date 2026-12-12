<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BusinessSetting;
use App\Models\InventoryBalance;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\SupplierRefund;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplierRefundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_supplier_refund_received_supports_partial_and_reversal_and_blocks_over_refund(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        [$supplier, $location, $variant] = $this->baseStockFixture(0);
        $this->configureAccounts();

        $purchase = $this->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $location->warehouse_id,
            'purchase_date' => now()->toDateString(),
            'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 100]],
        ])->assertCreated()->json();
        $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $ret = $this->postJson('/api/v1/purchase-returns', [
            'purchase_id' => $purchase['id'],
            'supplier_id' => $supplier->id,
            'reason' => 'Damaged',
            'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_cost' => 100, 'condition' => 'damaged']],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/purchase-returns/{$ret['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        $methodId = PaymentMethod::query()->where('slug', 'cash')->value('id');

        // Partial refund 50 of 200.
        $r1 = $this->postJson('/api/v1/supplier-refunds', [
            'supplier_id' => $supplier->id,
            'purchase_id' => $purchase['id'],
            'purchase_return_id' => $ret['id'],
            'payment_method_id' => $methodId,
            'amount' => 50,
            'reference' => 'CASH-REF-1',
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated()->json('data');
        $this->assertEquals('confirmed', $r1['status']);

        // Second partial refund 150 (total now 200).
        $r2 = $this->postJson('/api/v1/supplier-refunds', [
            'supplier_id' => $supplier->id,
            'purchase_return_id' => $ret['id'],
            'payment_method_id' => $methodId,
            'amount' => 150,
            'reference' => 'CASH-REF-2',
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertCreated()->json('data');

        // Over-refund blocked.
        $this->postJson('/api/v1/supplier-refunds', [
            'supplier_id' => $supplier->id,
            'purchase_return_id' => $ret['id'],
            'payment_method_id' => $methodId,
            'amount' => 1,
            'reference' => 'CASH-REF-3',
            'received_at' => now()->toDateString(),
            'status' => 'confirmed',
        ])->assertStatus(422);

        // Accounting: each confirmed refund posts Dr Cash / Cr AP.
        $entries = JournalEntry::query()->where('reference_type', SupplierRefund::class)->whereIn('reference_id', [$r1['id'], $r2['id']])->where('status', 'posted')->get();
        $this->assertCount(2, $entries);
        foreach ($entries as $entry) {
            $this->assertStringContainsString('[auto:supplier_refund_confirmed]', (string) $entry->memo);
            $lines = $entry->lines()->get();
            $this->assertEquals(0.0, round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2));
        }

        // Reverse one refund.
        $this->postJson("/api/v1/supplier-refunds/{$r2['id']}/reverse", ['reason' => 'Wrong amount'])->assertOk()->assertJsonPath('data.status', 'reversed');
        $this->assertDatabaseHas('journal_entries', [
            'reference_type' => SupplierRefund::class,
            'reference_id' => $r2['id'],
            'status' => 'posted',
        ]);
        $reversal = JournalEntry::query()->where('reference_type', SupplierRefund::class)->where('reference_id', $r2['id'])->where('memo', 'like', '[auto:supplier_refund_reversed]%')->first();
        $this->assertNotNull($reversal);

        // Supplier statement reflects refund received (cash/bank) separately.
        $statement = $this->getJson("/api/v1/print/supplier-statement/{$supplier->id}")->assertOk();
        $this->assertStringContainsString('Refunds received', $statement->getContent());
        $this->assertStringContainsString('SRF-', $statement->getContent());
    }

    private function configureAccounts(): void
    {
        $cash = Account::query()->create(['code' => '1000', 'name' => 'Cash', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $bank = Account::query()->create(['code' => '1100', 'name' => 'Bank', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $ap = Account::query()->create(['code' => '2000', 'name' => 'Accounts Payable', 'type' => 'liability', 'is_system' => false, 'is_active' => true]);
        $inventory = Account::query()->create(['code' => '1200', 'name' => 'Inventory', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);

        foreach ([
            'accounting.cash_account' => $cash->id,
            'accounting.bank_account' => $bank->id,
            'accounting.ap_account' => $ap->id,
            'accounting.inventory_account' => $inventory->id,
        ] as $key => $value) {
            BusinessSetting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value, 'group' => 'accounting']);
        }
    }

    /**
     * @return array{0: Supplier, 1: StockLocation, 2: ProductVariant}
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
            'sell_unit_id' => $unit->id,
            'cost_price' => 100,
            'sell_price' => 150,
            'is_active' => true,
        ]);
        $supplier = Supplier::query()->create(['name' => 'Supplier A', 'opening_balance' => $openingBalance, 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main Bin', 'code' => 'MAIN-A', 'is_active' => true]);
        return [$supplier, $location, $variant];
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);
        return $user;
    }
}
