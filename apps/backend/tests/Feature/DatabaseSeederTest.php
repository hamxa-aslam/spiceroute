<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_demo_admin_in_local_or_testing_environment(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@spiceroute.dev',
            'name' => 'Spice Route Admin',
        ]);
    }

    public function test_seeder_skips_demo_admin_in_production_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        // --force bypasses the console "Application In Production" confirmation
        // so the seeder's own production guard is what gets exercised here.
        $this->artisan('db:seed', [
            '--class' => DatabaseSeeder::class,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseMissing('users', [
            'email' => 'admin@spiceroute.dev',
        ]);
    }
}
