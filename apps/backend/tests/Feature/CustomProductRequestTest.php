<?php

namespace Tests\Feature;

use App\Models\CustomProductRequest;
use App\Models\Customer;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomProductRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function makeUser(string $suffix, array $permissions): User
    {
        $user = User::factory()->create(['email' => "cpr-{$suffix}@example.com"]);
        $role = Role::query()->create(['name' => "CPR {$suffix}", 'slug' => "cpr-{$suffix}"]);
        foreach ($permissions as $name) {
            $perm = Permission::query()->firstOrCreate(['name' => $name], ['group' => 'test']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeVariant(): ProductVariant
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'base_unit_id' => null, 'conversion_factor' => 1]);
        $product = Product::query()->create(['name' => 'Test Product', 'sku' => 'TP-'.uniqid(), 'base_unit_id' => $unit->id, 'is_active' => true]);

        return ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '1kg',
            'sku' => 'TPV-'.uniqid(),
            'packaging_quantity' => 1,
            'stock_unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_review_and_convert_custom_product_request_to_draft_sales_order(): void
    {
        $creator = $this->makeUser('creator', ['sales.create', 'sales.view']);
        $reviewer = $this->makeUser('reviewer', ['sales.view', 'sales.create', 'mobile.custom_requests.review']);
        $customer = Customer::query()->create(['name' => 'Req Customer']);
        $variant = $this->makeVariant();
        $warehouse = \App\Models\Warehouse::query()->create(['name' => 'Main WH', 'code' => 'WH-CPR']);

        $create = $this->actingAs($creator)->postJson('/api/v1/custom-product-requests', [
            'customer_id' => $customer->id,
            'requester_name' => 'Walk-in',
            'requested_date' => now()->toDateString(),
            'required_by_date' => now()->addDay()->toDateString(),
            'notes' => 'Need special pack',
            'items' => [[
                'variant_id' => $variant->id,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'quantity' => 3,
                'requested_price' => 120,
            ]],
        ]);
        $create->assertCreated();
        $id = $create->json('data.id');

        $this->assertDatabaseHas('custom_product_requests', ['id' => $id, 'status' => 'pending', 'customer_id' => $customer->id]);
        $this->assertDatabaseHas('custom_product_request_items', ['custom_product_request_id' => $id, 'variant_id' => $variant->id]);

        $approve = $this->actingAs($reviewer)->postJson("/api/v1/custom-product-requests/{$id}/review", [
            'status' => 'approved',
            'review_notes' => 'Approved for procurement',
        ]);
        $approve->assertOk()->assertJsonPath('data.status', 'approved');

        $convert = $this->actingAs($reviewer)->postJson("/api/v1/custom-product-requests/{$id}/convert-to-order", ['warehouse_id' => $warehouse->id]);
        $convert->assertCreated();
        $orderId = $convert->json('data.id');

        $this->assertDatabaseHas('custom_product_requests', ['id' => $id, 'status' => 'converted', 'converted_sales_order_id' => $orderId]);
        $this->assertDatabaseHas('sales_orders', ['id' => $orderId, 'status' => 'draft', 'customer_id' => $customer->id]);
        $this->assertDatabaseHas('sales_order_items', ['sales_order_id' => $orderId, 'variant_id' => $variant->id]);

        $request = CustomProductRequest::query()->findOrFail($id);
        $this->assertSame($reviewer->id, $request->reviewed_by);
    }

    public function test_custom_product_request_cannot_convert_without_mapped_variant_and_unauthorized_user_cannot_review(): void
    {
        $creator = $this->makeUser('creator2', ['sales.create', 'sales.view']);
        $noReview = $this->makeUser('noreview', ['sales.view']);
        $customer = Customer::query()->create(['name' => 'Req Customer 2']);

        $create = $this->actingAs($creator)->postJson('/api/v1/custom-product-requests', [
            'customer_id' => $customer->id,
            'requested_date' => now()->toDateString(),
            'items' => [[
                'product_name' => 'Unknown spice blend',
                'quantity' => 2,
            ]],
        ])->assertCreated();
        $id = $create->json('data.id');

        $this->actingAs($noReview)->postJson("/api/v1/custom-product-requests/{$id}/review", ['status' => 'approved'])
            ->assertForbidden();

        $reviewer = $this->makeUser('reviewer2', ['sales.view', 'sales.create', 'mobile.custom_requests.review']);
        $this->actingAs($reviewer)->postJson("/api/v1/custom-product-requests/{$id}/convert-to-order", [])
            ->assertStatus(422);
    }
}
