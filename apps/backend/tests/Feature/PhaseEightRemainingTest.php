<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseEightRemainingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
        $this->seed(ChartOfAccountsSeeder::class);
    }

    public function test_customer_pricing_rules_crud_and_resolve(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, , $variant] = $this->salesFixture();

        $this->postJson("/api/v1/customers/{$customer->id}/prices", [
            'variant_id' => $variant->id,
            'price' => 95,
        ])->assertCreated()->assertJsonPath('data.price', '95.00');

        $this->getJson("/api/v1/customers/{$customer->id}/prices")->assertOk()->assertJsonCount(1, 'data');

        $resolved = $this->getJson("/api/v1/pricing/resolve?customer_id={$customer->id}&variant_id={$variant->id}")
            ->assertOk()->json('data');
        $this->assertEquals('customer_price', $resolved['source']);
        $this->assertEquals(95.0, (float) $resolved['resolved_price']);

        $ruleId = $this->getJson("/api/v1/customers/{$customer->id}/prices")->json('data.0.id');
        $this->deleteJson("/api/v1/customers/{$customer->id}/prices/{$ruleId}")->assertOk();
        $this->getJson("/api/v1/customers/{$customer->id}/prices")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_category_crud_and_product_image_management(): void
    {
        Storage::fake('public');
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $cat = $this->postJson('/api/v1/categories', ['name' => 'Spices', 'sort_order' => 1])
            ->assertCreated()->json('data');
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonFragment(['name' => 'Spices']);
        $this->patchJson("/api/v1/categories/{$cat['id']}", ['name' => 'Whole Spices'])->assertOk()->assertJsonPath('data.name', 'Whole Spices');

        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'category_id' => $cat['id'], 'name' => 'Chili', 'sku' => 'CH-IMG', 'is_active' => true]);

        $upload = $this->post("/api/v1/products/{$product->id}/images", [
            'image' => UploadedFile::fake()->image('chili.jpg'),
            'alt_text' => 'Chili',
            'is_primary' => true,
        ])->assertCreated()->json('data');
        $this->assertTrue((bool) $upload['is_primary']);

        $this->getJson("/api/v1/products/{$product->id}")->assertOk()->assertJsonCount(1, 'data.images');
        $this->patchJson("/api/v1/products/{$product->id}/images/{$upload['id']}", ['alt_text' => 'Red Chili'])->assertOk()->assertJsonPath('data.alt_text', 'Red Chili');
        $this->deleteJson("/api/v1/products/{$product->id}/images/{$upload['id']}")->assertOk();
        $this->getJson("/api/v1/products/{$product->id}")->assertOk()->assertJsonCount(0, 'data.images');

        $product->update(['category_id' => null]);
        $this->deleteJson("/api/v1/categories/{$cat['id']}")->assertOk();
    }

    public function test_print_endpoints_and_drilldowns(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $supplier] = $this->salesFixture(withPurchase: true);

        $invoice = $this->createConfirmedInvoice($customer->id, $location, $variant->id);

        $this->get("/api/v1/print/invoices/{$invoice['id']}")->assertOk()->assertSee($invoice['invoice_no']);
        $this->get("/api/v1/print/delivery-notes/{$invoice['id']}")->assertOk()->assertSee('Delivery Note');
        $this->get("/api/v1/print/customer-statement/{$customer->id}")->assertOk()->assertSee($customer->name);
        $this->get("/api/v1/print/supplier-statement/{$supplier->id}")->assertOk()->assertSee($supplier->name);

        $recv = $this->getJson('/api/v1/reports/receivables-drilldown')->assertOk()->json('data');
        $this->assertArrayHasKey('total', $recv);
        $this->assertNotEmpty($recv['rows']);

        $pay = $this->getJson('/api/v1/reports/payables-drilldown')->assertOk()->json('data');
        $this->assertArrayHasKey('total', $pay);
        $this->assertNotEmpty($pay['rows']);
    }

    public function test_auto_posting_for_sale_payment_purchase_and_reversals(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        [$customer, $location, $variant, $supplier] = $this->salesFixture(withPurchase: true);

        $invoice = $this->createConfirmedInvoice($customer->id, $location, $variant->id);
        $this->assertDatabaseHas('journal_entries', [
            'reference_type' => 'App\\Models\\SalesInvoice',
            'reference_id' => $invoice['id'],
            'status' => 'posted',
        ]);
        $saleEntry = JournalEntry::query()->where('reference_type', 'App\\Models\\SalesInvoice')->where('reference_id', $invoice['id'])->where('memo', 'like', '[auto:sale_confirmed]%')->first();
        $this->assertNotNull($saleEntry);

        $cashId = PaymentMethod::query()->where('slug', 'cash')->value('id');
        $payment = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer->id, 'invoice_id' => $invoice['id'], 'payment_method_id' => $cashId,
            'amount' => 50, 'received_at' => now()->toISOString(), 'status' => 'confirmed',
        ])->assertCreated()->json('data');

        $ar = BusinessSetting::query()->where('key', 'accounting.ar_account')->value('value');
        $cash = BusinessSetting::query()->where('key', 'accounting.cash_account')->value('value');
        $arOk = $ar ? Account::query()->where('id', (int) $ar)->where('is_active', true)->exists() : false;
        $cashOk = $cash ? Account::query()->where('id', (int) $cash)->where('is_active', true)->exists() : false;
        $payEntry = JournalEntry::query()->where('reference_type', 'App\\Models\\Payment')->where('reference_id', $payment['id'])->where('memo', 'like', '[auto:payment_confirmed]%')->where('status', 'posted')->first();
        $this->assertNotNull($payEntry);

        $this->postJson("/api/v1/payments/{$payment['id']}/reverse", ['reason' => 'Test reversal'])->assertOk();
        $rev = JournalEntry::query()->where('reference_type', 'App\\Models\\Payment')->where('reference_id', $payment['id'])->where('memo', 'like', '[auto:payment_reversed]%')->first();
        $this->assertNotNull($rev);
        $this->assertEquals('reversed', $payEntry->fresh()->status);

        $purchase = Purchase::query()->latest('id')->first();
        $this->assertNotNull($purchase);
        $purchaseEntry = JournalEntry::query()->where('reference_type', 'App\\Models\\Purchase')->where('reference_id', $purchase->id)->where('memo', 'like', '[auto:purchase_confirmed]%')->first();
        $this->assertNotNull($purchaseEntry);
    }

    public function test_period_close_blocks_posting_and_opening_journal_posts(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $cash = Account::query()->where('code', '1110')->firstOrFail();
        $equity = Account::query()->create(['code' => '3100', 'name' => 'Opening Equity', 'type' => 'equity', 'is_system' => false, 'is_active' => true]);

        $this->postJson('/api/v1/accounting/period-close', ['closed_through' => now()->toDateString()])->assertOk();
        $this->getJson('/api/v1/accounting/period-status')->assertOk()->assertJsonPath('data.period_closed_through', now()->toDateString());

        // Posting on/before closed date should fail
        $this->postJson('/api/v1/journal-entries', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Should fail',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 10, 'credit' => 0],
                ['account_id' => $equity->id, 'debit' => 0, 'credit' => 10],
            ],
        ])->assertStatus(422);

        // Reopen and post opening journal
        $this->postJson('/api/v1/accounting/period-open', ['closed_through' => null])->assertOk();
        $this->postJson('/api/v1/accounting/opening-journal', [
            'entry_date' => now()->toDateString(),
            'memo' => 'Opening balances',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 1000, 'credit' => 0],
                ['account_id' => $equity->id, 'debit' => 0, 'credit' => 1000],
            ],
        ])->assertCreated()->assertJsonPath('data.status', 'posted');
    }

    private function createConfirmedInvoice(int $customerId, StockLocation $location, int $variantId): array
    {
        $invoice = $this->postJson('/api/v1/sales-invoices', [
            'customer_id' => $customerId,
            'warehouse_id' => $location->warehouse_id,
            'stock_location_id' => $location->id,
            'invoice_date' => now()->toDateString(),
            'items' => [['variant_id' => $variantId, 'quantity' => 1, 'unit_price' => 100]],
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/sales-invoices/{$invoice['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();

        return $invoice;
    }

    private function salesFixture(bool $withPurchase = false): array
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'allow_decimal' => true, 'is_active' => true]);
        $product = Product::query()->create(['base_unit_id' => $unit->id, 'name' => 'Chili', 'sku' => 'CH-'.random_int(100, 999), 'is_active' => true]);
        $variant = ProductVariant::query()->create(['product_id' => $product->id, 'name' => '1kg', 'sku' => 'CHV-'.random_int(100, 999), 'pack_size' => 1, 'stock_unit_id' => $unit->id, 'is_active' => true]);
        ProductPrice::query()->create(['variant_id' => $variant->id, 'cost_price' => 50, 'minimum_selling_price' => 80, 'standard_selling_price' => 100, 'effective_from' => now(), 'created_by' => null]);
        $supplier = Supplier::query()->create(['name' => 'Sup', 'is_active' => true]);
        $warehouse = Warehouse::query()->create(['name' => 'WH', 'code' => 'WH'.random_int(10, 99), 'is_active' => true]);
        $location = StockLocation::query()->create(['warehouse_id' => $warehouse->id, 'type' => 'warehouse', 'name' => 'Main', 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Cust', 'is_active' => true]);

        if ($withPurchase) {
            $purchase = $this->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'purchase_date' => now()->toDateString(),
                'items' => [['variant_id' => $variant->id, 'quantity' => 10, 'unit_cost' => 50]],
            ])->assertCreated()->json();
            $this->postJson("/api/v1/purchases/{$purchase['id']}/confirm", ['stock_location_id' => $location->id])->assertOk();
        }

        return [$customer, $location, $variant, $supplier];
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
