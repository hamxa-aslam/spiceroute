<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_settings_viewer_can_read_settings_but_not_update(): void
    {
        $viewer = $this->userWithRole(Role::ADMINISTRATOR);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('settings.business.currency', 'PKR')
            ->assertJsonPath('settings.business.timezone', 'Asia/Karachi');

        $this->putJson('/api/v1/settings', [
            'settings' => ['business' => ['name' => 'Changed']],
        ])->assertForbidden();
    }

    public function test_owner_can_update_settings_and_document_sequences_and_change_is_audited(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $this->putJson('/api/v1/settings', [
            'settings' => [
                'business' => [
                    'name' => 'Spice Route Pvt Ltd',
                    'currency' => 'PKR',
                    'timezone' => 'Asia/Karachi',
                ],
            ],
            'document_sequences' => [
                [
                    'document_type' => 'invoice',
                    'prefix' => 'SR-INV-',
                    'next_number' => 10,
                    'padding' => 5,
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('settings.business.name', 'Spice Route Pvt Ltd');

        $this->assertDatabaseHas('business_settings', [
            'key' => 'business.name',
        ]);
        $this->assertDatabaseHas('document_sequences', [
            'document_type' => 'invoice',
            'prefix' => 'SR-INV-',
            'next_number' => 10,
            'padding' => 5,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.updated']);
    }

    public function test_payment_methods_are_seeded_and_manageable_by_authorized_admin(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/payment-methods')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonFragment(['name' => 'Cash'])
            ->assertJsonFragment(['name' => 'Bank Transfer'])
            ->assertJsonFragment(['name' => 'Easypaisa'])
            ->assertJsonFragment(['name' => 'JazzCash'])
            ->assertJsonFragment(['name' => 'Other']);

        $create = $this->postJson('/api/v1/payment-methods', [
            'name' => 'Card',
            'sort_order' => 10,
            'is_active' => true,
        ])->assertCreated()->json('data');

        $this->patchJson('/api/v1/payment-methods/'.$create['id'], [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('payment_methods', ['name' => 'Card', 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_method.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment_method.updated']);
    }

    public function test_unauthorized_user_cannot_manage_payment_methods(): void
    {
        $salesman = $this->userWithRole(Role::SALESMAN);
        Sanctum::actingAs($salesman);

        $this->getJson('/api/v1/payment-methods')->assertForbidden();
        $this->postJson('/api/v1/payment-methods', ['name' => 'Card'])->assertForbidden();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
