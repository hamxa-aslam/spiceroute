<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RbacSeeder::class);
        // Demo endpoint used as authorization probe; enable explicitly for this test.
        config(['app.demo_endpoints_enabled' => true]);
    }

    public function test_unauthenticated_access_returns_401(): void
    {
        $this->getJson('/api/v1/admin-check')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_user_without_roles_receives_403(): void
    {
        $regularUser = User::factory()->create();

        Sanctum::actingAs($regularUser);

        $this->getJson('/api/v1/admin-check')
            ->assertStatus(403)
            ->assertJson(['message' => 'This action is unauthorized.']);
    }

    public function test_user_with_required_permission_receives_200(): void
    {
        $user = $this->userWithRole(Role::ADMINISTRATOR);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin-check')
            ->assertOk()
            ->assertJson([
                'message' => 'Welcome to the authorized admin area.',
                'user' => $user->email,
            ]);
    }

    public function test_owner_is_authorized_even_without_permission_rows(): void
    {
        $owner = $this->userWithRole(Role::OWNER);

        $ownerRole = Role::query()->where('slug', Role::OWNER)->firstOrFail();
        $ownerRole->permissions()->sync([]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/admin-check')->assertOk();
    }

    private function userWithRole(string $slug): User
    {
        $user = User::factory()->create();
        $user->assignRole($slug);

        return $user;
    }
}
