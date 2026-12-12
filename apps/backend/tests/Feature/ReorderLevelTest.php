<?php

namespace Tests\Feature;

use App\Models\InventoryBalance;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockLocation;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReorderLevelTest extends TestCase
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
        $user = User::factory()->create(['email' => "reorder-{$suffix}@example.com"]);
        $role = Role::query()->create(['name' => "REORDER {$suffix}", 'slug' => "reorder-{$suffix}"]);
        foreach ($permissions as $name) {
            $perm = Permission::query()->firstOrCreate(['name' => $name], ['group' => 'test']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeVariant(string $sku, ?string $reorderLevel): ProductVariant
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'base_unit_id' => null, 'conversion_factor' => 1]);
        $product = Product::query()->create(['name' => 'Spice '.$sku, 'sku' => $sku.'-P', 'base_unit_id' => $unit->id, 'is_active' => true]);

        return ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '1kg',
            'sku' => $sku,
            'pack_size' => 1,
            'reorder_level' => $reorderLevel,
            'stock_unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }

    private function makeLocation(): StockLocation
    {
        return StockLocation::query()->create(['type' => 'warehouse', 'name' => 'Main Store', 'is_active' => true]);
    }

    private function balance(StockLocation $location, ProductVariant $variant, float $qty): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'stock_location_id' => $location->id,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'average_cost' => 10,
            'updated_at' => now(),
        ]);
    }

    public function test_low_stock_uses_configured_reorder_level_per_variant_and_location(): void
    {
        $user = $this->makeUser('viewer', ['inventory.view', 'products.update']);
        $location = $this->makeLocation();

        $atLevel = $this->makeVariant('LOW-1', '5');
        $above = $this->makeVariant('LOW-2', '5');
        $noLevel = $this->makeVariant('LOW-3', null);

        $this->balance($location, $atLevel, 5);
        $this->balance($location, $above, 6);
        $this->balance($location, $noLevel, 1);

        $response = $this->actingAs($user)->getJson('/api/v1/inventory/low-stock')->assertOk();
        $rows = collect($response->json('data'));

        $this->assertCount(1, $rows);
        $this->assertSame($atLevel->id, $rows[0]['variant_id']);
        $this->assertEquals(5, (float) $rows[0]['quantity']);
        $this->assertEquals(5, (float) $rows[0]['reorder_level']);
        $this->assertEquals(0, (float) $rows[0]['shortfall']);
        $this->assertFalse($rows[0]['is_out_of_stock']);

        $this->actingAs($user)->getJson("/api/v1/inventory/low-stock?stock_location_id={$location->id}")
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_reorder_level_is_configurable_through_variant_update_and_requires_permission(): void
    {
        $manager = $this->makeUser('manager', ['inventory.view', 'products.update']);
        $viewer = $this->makeUser('viewer2', ['inventory.view']);
        $location = $this->makeLocation();
        $variant = $this->makeVariant('LOW-4', null);
        $this->balance($location, $variant, 2);

        $this->actingAs($viewer)->getJson('/api/v1/inventory/low-stock')->assertOk()->assertJsonCount(0, 'data');

        $this->actingAs($viewer)->patchJson("/api/v1/products/{$variant->product_id}/variants/{$variant->id}", [
            'reorder_level' => 3,
        ])->assertForbidden();

        $this->actingAs($manager)->patchJson("/api/v1/products/{$variant->product_id}/variants/{$variant->id}", [
            'reorder_level' => 3,
        ])->assertOk();

        $this->assertEquals(3, (float) $variant->fresh()->reorder_level);

        $this->actingAs($viewer)->getJson('/api/v1/inventory/low-stock')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.variant_id', $variant->id);

        $this->actingAs($manager)->patchJson("/api/v1/products/{$variant->product_id}/variants/{$variant->id}", [
            'reorder_level' => null,
        ])->assertOk();

        $this->assertNull($variant->fresh()->reorder_level);
        $this->actingAs($viewer)->getJson('/api/v1/inventory/low-stock')->assertOk()->assertJsonCount(0, 'data');
    }
}
