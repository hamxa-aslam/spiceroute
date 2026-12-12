<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PhaseFiveSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_duplicate_sync_batch_is_idempotent_and_client_uuid_duplicates_are_reported(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/sync/devices', [
            'device_id' => 'device-1',
            'platform' => 'android',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $batchUuid = '11111111-1111-1111-1111-111111111111';
        $payload = [
            'device_id' => 'device-1',
            'batch_uuid' => $batchUuid,
            'items' => [
                [
                    'entity_type' => 'payment',
                    'client_uuid' => '22222222-2222-2222-2222-222222222222',
                    'payload' => ['amount' => 100],
                ],
            ],
        ];

        $first = $this->postJson('/api/v1/sync/push', $payload)->assertCreated();
        $first->assertJsonPath('idempotent', false);
        $first->assertJsonPath('data.summary.accepted', 1);

        $second = $this->postJson('/api/v1/sync/push', $payload)->assertOk();
        $second->assertJsonPath('idempotent', true);

        $this->assertDatabaseCount('sync_batches', 1);

        // Different batch, same client_uuid should be reported duplicate
        $third = $this->postJson('/api/v1/sync/push', [
            'device_id' => 'device-1',
            'batch_uuid' => '33333333-3333-3333-3333-333333333333',
            'items' => [
                [
                    'entity_type' => 'payment',
                    'client_uuid' => '22222222-2222-2222-2222-222222222222',
                    'payload' => ['amount' => 100],
                ],
            ],
        ])->assertCreated();

        $third->assertJsonPath('data.summary.duplicates', 1);
        $third->assertJsonPath('data.summary.accepted', 0);
    }

    public function test_conflicts_are_surfaced_and_can_be_resolved(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/sync/devices', ['device_id' => 'device-2'])->assertCreated();

        $this->postJson('/api/v1/sync/push', [
            'device_id' => 'device-2',
            'batch_uuid' => '44444444-4444-4444-4444-444444444444',
            'items' => [
                [
                    'entity_type' => 'sales_invoice',
                    'client_uuid' => '55555555-5555-5555-5555-555555555555',
                    'payload' => ['_conflict' => true, 'total' => 100],
                ],
            ],
        ])->assertCreated()->assertJsonPath('data.summary.conflicts', 1);

        $conflicts = $this->getJson('/api/v1/sync/conflicts?status=unresolved')->assertOk();
        $this->assertEquals(1, $conflicts->json('total'));
        $conflictId = $conflicts->json('data.0.id');

        $this->postJson("/api/v1/sync/conflicts/{$conflictId}/resolve", [
            'status' => 'resolved',
            'resolution_note' => 'Kept server version',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->assertDatabaseHas('sync_conflicts', ['id' => $conflictId, 'status' => 'resolved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sync_conflict.resolved']);
    }

    public function test_idempotency_key_header_replays_same_response(): void
    {
        $user = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/sync/devices', ['device_id' => 'device-3'])->assertCreated();

        $payload = [
            'device_id' => 'device-3',
            'batch_uuid' => '66666666-6666-6666-6666-666666666666',
            'items' => [],
        ];
        $headers = ['Idempotency-Key' => 'idem-key-1'];

        $first = $this->postJson('/api/v1/sync/push', $payload, $headers)->assertCreated();
        $second = $this->postJson('/api/v1/sync/push', $payload, $headers)->assertCreated();

        $this->assertEquals($first->json('data.id'), $second->json('data.id'));
        $this->assertEquals('true', $second->headers->get('X-Idempotency-Replayed'));
        $this->assertDatabaseCount('sync_batches', 1);
    }

    public function test_sync_device_scoping_prevents_cross_user_access(): void
    {
        $owner = $this->userWithRole(Role::OWNER);
        Sanctum::actingAs($owner);
        $this->postJson('/api/v1/sync/devices', ['device_id' => 'device-owner'])->assertCreated();

        $other = $this->userWithRole(Role::SALESMAN);
        Sanctum::actingAs($other);

        $this->postJson('/api/v1/sync/push', [
            'device_id' => 'device-owner',
            'batch_uuid' => '77777777-7777-7777-7777-777777777777',
            'items' => [],
        ])->assertStatus(422);
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
