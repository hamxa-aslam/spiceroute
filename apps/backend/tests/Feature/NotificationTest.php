<?php

namespace Tests\Feature;

use App\Models\Customer;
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

class NotificationTest extends TestCase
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
        $user = User::factory()->create(['email' => "notify-{$suffix}@example.com"]);
        $role = Role::query()->create(['name' => "NOTIFY {$suffix}", 'slug' => "notify-{$suffix}"]);
        foreach ($permissions as $name) {
            $perm = Permission::query()->firstOrCreate(['name' => $name], ['group' => 'test']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeLowStockBalance(): ProductVariant
    {
        $unit = Unit::query()->create(['name' => 'Kg', 'symbol' => 'kg', 'base_unit_id' => null, 'conversion_factor' => 1]);
        $product = Product::query()->create(['name' => 'Chilli Powder', 'sku' => 'CHP-1', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'name' => '1kg',
            'sku' => 'CHP-1-1KG',
            'pack_size' => 1,
            'reorder_level' => 5,
            'stock_unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $location = StockLocation::query()->create(['type' => 'warehouse', 'name' => 'Main Store', 'is_active' => true]);

        InventoryBalance::query()->create([
            'stock_location_id' => $location->id,
            'variant_id' => $variant->id,
            'quantity' => 5,
            'average_cost' => 10,
            'updated_at' => now(),
        ]);

        return $variant;
    }

    private function makeIndebtedCustomer(): Customer
    {
        return Customer::query()->create([
            'name' => 'Karachi Traders',
            'credit_limit' => 500,
            'opening_balance' => 1000,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function byKey(array $rows): array
    {
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[$row['key']] = $row;
        }

        return $keyed;
    }

    public function test_alerts_are_permission_filtered_deduplicated_and_carry_read_state(): void
    {
        // A guest cannot read the inbox.
        $this->getJson('/api/v1/notifications')->assertUnauthorized();

        $manager = $this->makeUser('manager', ['inventory.view', 'reports.view']);
        $viewer = $this->makeUser('viewer', ['reports.view']);

        $this->makeLowStockBalance();
        $customer = $this->makeIndebtedCustomer();

        $managerResponse = $this->actingAs($manager)->getJson('/api/v1/notifications')->assertOk();
        $managerRows = $this->byKey($managerResponse->json('data'));

        $lowStockKey = 'low_stock:inventory_balance:'.InventoryBalance::query()->firstOrFail()->id;
        $this->assertArrayHasKey($lowStockKey, $managerRows);
        $this->assertSame('low_stock', $managerRows[$lowStockKey]['type']);
        $this->assertSame('warning', $managerRows[$lowStockKey]['severity']);
        $this->assertFalse($managerRows[$lowStockKey]['read']);
        $this->assertStringContainsString('Chilli Powder', $managerRows[$lowStockKey]['message']);

        $this->assertArrayHasKey('customer_outstanding:customer:'.$customer->id, $managerRows);
        $this->assertArrayHasKey('credit_limit_breach:customer:'.$customer->id, $managerRows);

        // Stable keys collapse duplicates even when the endpoint is hit twice.
        $this->assertCount(count($managerRows), $managerResponse->json('data'));
        $this->assertSame($managerResponse->json('meta.count'), $managerResponse->json('meta.unread_count'));

        // A user without inventory.view must not receive inventory alerts.
        $viewerRows = $this->byKey(
            $this->actingAs($viewer)->getJson('/api/v1/notifications')->assertOk()->json('data')
        );
        $this->assertArrayNotHasKey($lowStockKey, $viewerRows);
        $this->assertArrayHasKey('customer_outstanding:customer:'.$customer->id, $viewerRows);

        // Marking read ignores unknown keys and updates unread counts.
        $mark = $this->actingAs($manager)->postJson('/api/v1/notifications/read', [
            'keys' => [$lowStockKey, 'does-not-exist'],
        ])->assertOk();
        $this->assertSame(1, $mark->json('data.marked'));

        $afterRead = $this->actingAs($manager)->getJson('/api/v1/notifications')->assertOk();
        $afterRows = $this->byKey($afterRead->json('data'));
        $this->assertTrue($afterRows[$lowStockKey]['read']);
        $this->assertNotNull($afterRows[$lowStockKey]['read_at']);
        $this->assertSame(count($afterRows) - 1, $afterRead->json('meta.unread_count'));

        $unreadOnly = $this->actingAs($manager)->getJson('/api/v1/notifications?unread=1')->assertOk();
        $this->assertArrayNotHasKey($lowStockKey, $this->byKey($unreadOnly->json('data')));

        // Mark all read clears the badge.
        $this->actingAs($manager)->postJson('/api/v1/notifications/read-all')->assertOk()
            ->assertJsonPath('data.marked', count($afterRows))
            ->assertJsonPath('meta.unread_count', 0);

        $allRead = $this->actingAs($manager)->getJson('/api/v1/notifications')->assertOk();
        $this->assertSame(0, $allRead->json('meta.unread_count'));
        foreach ($allRead->json('data') as $row) {
            $this->assertTrue($row['read']);
        }
    }

    public function test_read_state_is_isolated_per_user(): void
    {
        $owner = $this->makeUser('owner-a', ['inventory.view']);
        $other = $this->makeUser('owner-b', ['inventory.view']);

        $this->makeLowStockBalance();
        $key = 'low_stock:inventory_balance:'.InventoryBalance::query()->firstOrFail()->id;

        $this->actingAs($owner)->postJson('/api/v1/notifications/read', ['keys' => [$key]])->assertOk();

        $ownerRows = $this->byKey($this->actingAs($owner)->getJson('/api/v1/notifications')->json('data'));
        $otherRows = $this->byKey($this->actingAs($other)->getJson('/api/v1/notifications')->json('data'));

        $this->assertTrue($ownerRows[$key]['read']);
        $this->assertFalse($otherRows[$key]['read']);
        $this->assertSame(0, $this->actingAs($owner)->getJson('/api/v1/notifications')->json('meta.unread_count'));
        $this->assertSame(1, $this->actingAs($other)->getJson('/api/v1/notifications')->json('meta.unread_count'));
    }
}
