<?php

namespace Tests\Feature;

use App\Jobs\ProcessExampleJob;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_test_endpoint_is_not_available_when_demo_endpoints_disabled(): void
    {
        config(['app.demo_endpoints_enabled' => false]);
        Queue::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/queue-test')->assertStatus(404);
        Queue::assertNothingPushed();
    }

    public function test_queue_test_endpoint_requires_authorized_user_when_demo_enabled(): void
    {
        config(['app.demo_endpoints_enabled' => true]);
        Queue::fake();

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/queue-test')->assertStatus(403);
        Queue::assertNothingPushed();
    }

    public function test_queue_job_can_be_dispatched_when_demo_enabled_for_authorized_user(): void
    {
        config(['app.demo_endpoints_enabled' => true]);
        Queue::fake();
        $this->seed(RbacSeeder::class);

        $user = User::factory()->create([
            'email' => 'worker@spiceroute.dev',
        ]);
        $role = Role::query()->where('slug', 'owner')->first();
        $user->roles()->sync([$role->id]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/queue-test');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'queued',
                'message' => 'Job dispatched to Redis queue successfully.',
            ]);

        Queue::assertPushed(ProcessExampleJob::class);
    }

    public function test_demo_task_and_admin_check_endpoints_are_blocked_by_default(): void
    {
        config(['app.demo_endpoints_enabled' => false]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/tasks')->assertStatus(404);
        $this->getJson('/api/v1/admin-check')->assertStatus(404);
    }

    public function test_demo_task_and_admin_check_endpoints_work_when_explicitly_enabled(): void
    {
        config(['app.demo_endpoints_enabled' => true]);
        $this->seed(RbacSeeder::class);

        $user = User::factory()->create();
        $role = Role::query()->where('slug', 'owner')->first();
        $user->roles()->sync([$role->id]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/tasks')->assertOk()->assertJsonStructure(['tasks']);
        $this->getJson('/api/v1/admin-check')->assertOk()->assertJsonStructure(['message', 'user']);
    }
}
