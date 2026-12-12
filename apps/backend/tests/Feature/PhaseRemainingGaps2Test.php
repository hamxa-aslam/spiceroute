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
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseRemainingGaps2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_bank_reconciliation_import_match_and_finalize_guard(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $account = Account::query()->create(['code' => '1100-B', 'name' => 'Bank Ledger', 'type' => 'asset', 'is_active' => true]);
        $bank = BankAccount::query()->create(['name' => 'Main Bank', 'bank_name' => 'MB', 'account_id' => $account->id, 'opening_balance' => 1000, 'is_active' => true]);

        $create = $this->postJson('/api/v1/bank-reconciliations', [
            'bank_account_id' => $bank->id,
            'statement_date' => now()->toDateString(),
            'statement_ending_balance' => 1000,
        ])->assertCreated();
        $id = $create->json('data.id');

        $csv = "date,description,reference,amount\n2026-12-01,Deposit,DEP1,500\n2026-12-02,Bank fee,FEE1,-20";
        $file = UploadedFile::fake()->createWithContent('statement.csv', $csv);
        $this->post('/api/v1/bank-reconciliations/'.$id.'/import', ['file' => $file])->assertOk()->assertJsonPath('data.created', 2);

        $detail = $this->getJson('/api/v1/bank-reconciliations/'.$id)->assertOk();
        $lineId = $detail->json('data.lines.0.id');

        $this->postJson('/api/v1/bank-reconciliations/'.$id.'/finalize')->assertStatus(422);

        $this->patchJson('/api/v1/bank-reconciliations/'.$id.'/lines/'.$lineId, ['match_status' => 'ignored', 'cleared' => true])->assertOk();
        $line2 = $detail->json('data.lines.1.id');
        $this->patchJson('/api/v1/bank-reconciliations/'.$id.'/lines/'.$line2, ['match_status' => 'ignored', 'cleared' => true])->assertOk();
        $this->postJson('/api/v1/bank-reconciliations/'.$id.'/finalize')->assertOk()->assertJsonPath('data.status', 'reconciled');
    }

    public function test_batch_ledger_and_explicit_batch_outgoing_validation(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $unit = Unit::query()->create(['name' => 'Pc', 'symbol' => 'pc', 'allow_decimal' => false, 'is_active' => true]);
        $product = Product::query()->create(['name' => 'Spice', 'sku' => 'SP-2', 'base_unit_id' => $unit->id, 'track_batch' => true, 'track_expiry' => true, 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => 'Pack', 'sku' => 'SP-2P', 'stock_unit_id' => $unit->id, 'is_active' => true]);
        $wh = Warehouse::query()->create(['name' => 'Main', 'code' => 'WHB1', 'is_active' => true]);
        $loc = StockLocation::query()->create(['warehouse_id' => $wh->id, 'type' => 'warehouse', 'name' => 'Main loc', 'is_active' => true]);

        $this->postJson('/api/v1/stock-adjustments', [
            'location_id' => $loc->id,
            'reason' => 'Initial',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 10, 'batch_no' => 'B-OLD', 'expiry_date' => now()->addDays(5)->toDateString()],
                ['variant_id' => $variant->id, 'quantity' => 5, 'unit_cost' => 10, 'batch_no' => 'B-NEW', 'expiry_date' => now()->addDays(30)->toDateString()],
            ],
        ])->assertCreated();

        $ledger = $this->getJson('/api/v1/inventory/batch-balances?stock_location_id='.$loc->id)->assertOk()->json('data');
        $this->assertSame('B-OLD', $ledger[0]['batch_no']);

        $this->postJson('/api/v1/stock-adjustments', [
            'location_id' => $loc->id,
            'reason' => 'Issue',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => -6, 'unit_cost' => 10, 'batch_no' => 'B-OLD', 'expiry_date' => now()->addDays(5)->toDateString()],
            ],
        ])->assertStatus(422);

        $this->postJson('/api/v1/stock-adjustments', [
            'location_id' => $loc->id,
            'reason' => 'Issue',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => -2, 'unit_cost' => 10, 'batch_no' => 'B-OLD', 'expiry_date' => now()->addDays(5)->toDateString()],
            ],
        ])->assertCreated();
    }

    public function test_trip_return_verification_reconciles_and_moves_stock(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::OWNER));
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Chili', 'sku' => 'CH-R', 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'stock_unit_id' => $unit->id, 'name' => '1kg', 'sku' => 'CH-R-1', 'is_active' => true]);
        $wh = Warehouse::query()->create(['name' => 'Main', 'code' => 'WHR', 'is_active' => true]);
        $main = StockLocation::query()->create(['warehouse_id' => $wh->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $damaged = StockLocation::query()->create(['warehouse_id' => $wh->id, 'type' => 'damaged', 'name' => 'Damaged', 'is_active' => true]);
        $emp = \App\Models\Employee::query()->create(['employee_no' => 'E-R', 'name' => 'Salesman', 'is_active' => true]);

        $this->postJson('/api/v1/stock-adjustments', ['location_id' => $main->id, 'reason' => 'Seed', 'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 5]]])->assertCreated();
        $trip = $this->postJson('/api/v1/trips', ['warehouse_id' => $wh->id, 'trip_date' => now()->toDateString(), 'salesmen' => [['employee_id' => $emp->id]]])->assertCreated()->json('data');
        $sheet = $this->postJson('/api/v1/loading-sheets', ['trip_id' => $trip['id'], 'warehouse_id' => $wh->id, 'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 5]]])->assertCreated()->json('data');
        $this->postJson('/api/v1/loading-sheets/'.$sheet['id'].'/approve', ['from_location_id' => $main->id])->assertOk();

        $this->postJson('/api/v1/trips/'.$trip['id'].'/return-verifications', ['items' => [[
            'variant_id' => $variant->id,
            'loaded_qty' => 10,
            'sold_qty' => 7,
            'sellable_returned_qty' => 2,
            'damaged_returned_qty' => 1,
            'expired_returned_qty' => 0,
            'missing_qty' => 0,
            'sellable_location_id' => $main->id,
            'non_sellable_location_id' => $damaged->id,
        ]]])->assertCreated();

        $this->postJson('/api/v1/trips/'.$trip['id'].'/return-verifications/verify', [
            'sellable_location_id' => $main->id,
            'non_sellable_location_id' => $damaged->id,
        ])->assertOk()->assertJsonPath('summary.status', 'reconciled');

        $this->assertDatabaseHas('inventory_balances', ['stock_location_id' => $main->id, 'variant_id' => $variant->id, 'quantity' => 2.000]);
        $this->assertDatabaseHas('inventory_balances', ['stock_location_id' => $damaged->id, 'variant_id' => $variant->id, 'quantity' => 1.000]);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
