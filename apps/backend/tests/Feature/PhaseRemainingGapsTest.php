<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseRemainingGapsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_variant_can_be_updated_and_deleted_when_no_history(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Tea', 'sku' => 'TEA-1', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'TEA-1KG', 'stock_unit_id' => $unit->id, 'is_active' => true]);

        $this->patchJson("/api/v1/products/{$product->id}/variants/{$variant->id}", [
            'name' => '1 KG',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.name', '1 KG')->assertJsonPath('data.is_active', false);

        $this->deleteJson("/api/v1/products/{$product->id}/variants/{$variant->id}")
            ->assertOk();
        $this->assertDatabaseMissing('product_variants', ['id' => $variant->id]);
    }

    public function test_stock_adjustment_accepts_batch_and_expiry(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $unit = Unit::query()->create(['name' => 'Pc', 'symbol' => 'pc', 'allow_decimal' => false, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Spice', 'sku' => 'SP-1', 'base_unit_id' => $unit->id, 'track_batch' => true, 'track_expiry' => true, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => 'Pack', 'sku' => 'SP-P', 'stock_unit_id' => $unit->id, 'is_active' => true]);
        $wh = Warehouse::query()->create(['name' => 'Main', 'code' => 'WH1', 'is_active' => true]);
        $loc = StockLocation::query()->create(['warehouse_id' => $wh->id, 'type' => 'warehouse', 'name' => 'Main loc', 'is_active' => true]);

        $this->postJson('/api/v1/stock-adjustments', [
            'location_id' => $loc->id,
            'reason' => 'Initial stock',
            'items' => [[
                'variant_id' => $variant->id,
                'quantity' => 5,
                'unit_cost' => 10,
                'batch_no' => 'B-001',
                'expiry_date' => now()->addDays(20)->toDateString(),
            ]],
        ])->assertCreated();

        $this->assertDatabaseHas('inventory_movements', [
            'variant_id' => $variant->id,
            'batch_no' => 'B-001',
            'movement_type' => 'adjustment',
        ]);
    }

    public function test_inventory_valuation_endpoint_returns_rows(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));

        $this->getJson('/api/v1/reports/inventory-valuation')
            ->assertOk()
            ->assertJsonStructure(['data' => ['total_value', 'rows', 'expiring_or_recent_batches']]);
    }

    public function test_bank_reconciliation_can_be_created_and_finalized(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $account = Account::query()->create(['code' => '1100-T', 'name' => 'Test Bank Ledger', 'type' => 'asset', 'is_active' => true]);
        $bank = BankAccount::query()->create(['name' => 'Test Bank', 'bank_name' => 'TB', 'account_id' => $account->id, 'opening_balance' => 1000, 'is_active' => true]);

        $create = $this->postJson('/api/v1/bank-reconciliations', [
            'bank_account_id' => $bank->id,
            'statement_date' => now()->toDateString(),
            'statement_ending_balance' => 1000,
        ])->assertCreated();

        $id = $create->json('data.id');

        $line = $this->postJson("/api/v1/bank-reconciliations/{$id}/lines", [
            'description' => 'Bank charge',
            'amount' => -10,
            'cleared' => true,
        ])->assertCreated();

        // F-007: unmatched lines block finalize unless explicitly forced.
        $this->patchJson("/api/v1/bank-reconciliations/{$id}/lines/".$line->json('data.id'), [
            'match_status' => 'ignored',
            'cleared' => true,
        ])->assertOk();

        $this->postJson("/api/v1/bank-reconciliations/{$id}/finalize")
            ->assertOk()
            ->assertJsonPath('data.status', 'reconciled');
    }

    public function test_trip_show_returns_loading_sheets(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $wh = Warehouse::query()->create(['name' => 'Main', 'code' => 'WH2', 'is_active' => true]);
        $emp = \App\Models\Employee::query()->create(['employee_no' => 'E-1', 'name' => 'Salesman', 'is_active' => true]);

        $trip = $this->postJson('/api/v1/trips', [
            'warehouse_id' => $wh->id,
            'trip_date' => now()->toDateString(),
            'salesmen' => [['employee_id' => $emp->id]],
        ])->assertCreated()->json('data');

        $this->getJson("/api/v1/trips/{$trip['id']}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'loading_sheets', 'settlement']]);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
